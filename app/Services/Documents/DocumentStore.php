<?php

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Support\FullText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The documents of the team, addressed as `scope/slug`, with the same rules as
 * the memory: changing one needs the version that was read, every change keeps
 * the version before, documents are archived and not deleted.
 *
 * A document is either text written in Markdown (by a person or an agent) or
 * an uploaded file, whose text is extracted for search and reading. Files live
 * on the local disk under `documents/<id>/`, one file per version, and are never
 * overwritten: the history can always give back the file of an old version.
 */
class DocumentStore
{
    public const MAX_BODY = 2_000_000;

    public const MAX_UPLOAD_KB = 20 * 1024;

    public const DISK = 'local';

    public function __construct(
        private readonly MemoryStore $memory,
        private readonly TextExtractor $extractor,
    ) {}

    /** Filters: `scope` (its sub-scopes included), `q` (title, description, text), `archived`. Without the text. */
    public function list(array $filters = []): Collection
    {
        $scope = ! empty($filters['scope']) ? $this->memory->scope($filters['scope']) : null;
        $q = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 200);

        $query = Document::query()
            ->with('scope')
            ->when(! empty($filters['archived']), fn ($q) => $q->whereNotNull('documents.archived_at'), fn ($q) => $q->whereNull('documents.archived_at'))
            ->when($scope !== null, fn ($q) => $q->whereIn('documents.scope_id', $scope->withChildrenIds()))
            ->orderByDesc('documents.updated_at')
            ->select('documents.*');

        $documents = null;

        // Full text first (every word, by relevance), then LIKE for pieces of words and symbols.
        if ($q !== '') {
            $ranked = clone $query;
            $documents = FullText::apply($ranked, 'documents', $q) ? $ranked->get() : null;

            if ($documents === null || $documents->isEmpty()) {
                $needle = '%'.addcslashes($q, '\\%_').'%';
                $documents = $query->where(fn ($w) => $w->whereRaw("documents.slug like ? escape '\\'", [$needle])
                    ->orWhereRaw("documents.title like ? escape '\\'", [$needle])
                    ->orWhereRaw("documents.description like ? escape '\\'", [$needle])
                    ->orWhereRaw("documents.body like ? escape '\\'", [$needle]))->get();
            }
        }

        return ($documents ?? $query->get())
            ->each(fn (Document $document) => $document->setAttribute('length', mb_strlen($document->body))->makeHidden('body'));
    }

    public function find(string $address): Document
    {
        [$scope, $slug] = $this->memory->address($address);

        $document = Document::query()->with('scope')->where('scope_id', $scope->id)->where('slug', $slug)->first();

        if ($document === null) {
            throw new HttpException(404, __('document not found: :address', ['address' => "{$scope->key}/{$slug}"]));
        }

        return $document;
    }

    /**
     * Creates a text document or writes a new version of it.
     *
     * `address`, `title`, `description`, `body` (Markdown), `note` (what
     * changed), `version` (needed to change an existing one).
     *
     * @return array{document: Document, created: bool, changed: bool}
     */
    public function saveText(array $data, string $author, ?User $user): array
    {
        [$scope, $slug] = $this->memory->address($data['address'] ?? '', strict: true);
        $body = $this->body($data['body'] ?? '');

        return DB::transaction(function () use ($data, $scope, $slug, $body, $author, $user) {
            $document = Document::query()->where('scope_id', $scope->id)->where('slug', $slug)->lockForUpdate()->first();

            if ($document === null) {
                $document = Document::query()->create([
                    'scope_id' => $scope->id,
                    'slug' => $slug,
                    'title' => $this->title($data['title'] ?? null),
                    'description' => $this->memory->description($data['description'] ?? null),
                    'kind' => 'text',
                    'body' => $body,
                    'note' => $this->note($data['note'] ?? null),
                    'version' => 1,
                    'author' => $author,
                    'author_id' => $user?->id,
                ]);

                return ['document' => $document->load('scope'), 'created' => true, 'changed' => true];
            }

            $this->refuseRepository($document);
            $this->checkVersion($document, $data['version'] ?? null);

            if ($document->kind !== 'text') {
                throw new HttpException(409, __(':address is an uploaded file: a new version is uploaded from the document page', ['address' => "{$scope->key}/{$slug}"]));
            }

            $next = [
                'title' => array_key_exists('title', $data) ? $this->title($data['title']) : $document->title,
                'description' => array_key_exists('description', $data) ? $this->memory->description($data['description']) : $document->description,
                'body' => $body,
            ];

            if (collect($next)->every(fn ($value, $key) => $value === $document->{$key})) {
                return ['document' => $document->load('scope'), 'created' => false, 'changed' => false];
            }

            $this->keepVersion($document, 'update', $author);
            $document->fill([...$next, 'note' => $this->note($data['note'] ?? null), 'version' => $document->version + 1, 'author' => $author, 'author_id' => $user?->id])->save();

            return ['document' => $document->load('scope'), 'created' => false, 'changed' => true];
        });
    }

    /**
     * Uploads a file as a new document, or as a new version of one (then
     * `version` is needed). The text is extracted for search and reading.
     *
     * @return array{document: Document, created: bool, extracted: bool}
     */
    public function saveFile(array $data, UploadedFile $file, string $author, ?User $user): array
    {
        [$scope, $slug] = $this->memory->address($data['address'] ?? '', strict: true);

        $fileName = $this->fileName($file->getClientOriginalName());
        ['text' => $text, 'extracted' => $extracted] = $this->extractor->extract($file->getRealPath(), $fileName);
        $sha256 = hash_file('sha256', $file->getRealPath());

        return DB::transaction(function () use ($data, $scope, $slug, $file, $fileName, $text, $extracted, $sha256, $author, $user) {
            $document = Document::query()->where('scope_id', $scope->id)->where('slug', $slug)->lockForUpdate()->first();
            $created = $document === null;

            if ($created) {
                $document = Document::query()->create([
                    'scope_id' => $scope->id,
                    'slug' => $slug,
                    'title' => $this->title($data['title'] ?? null),
                    'description' => $this->memory->description($data['description'] ?? null),
                    'kind' => 'file',
                    'body' => '',
                    'version' => 1,
                    'author' => $author,
                    'author_id' => $user?->id,
                ]);
            } else {
                $this->refuseRepository($document);
                $this->checkVersion($document, $data['version'] ?? null);
                $this->keepVersion($document, 'update', $author);
                $document->version++;
            }

            $path = $file->storeAs("documents/{$document->id}", "v{$document->version}-{$fileName}", self::DISK);

            $document->fill([
                'kind' => 'file',
                'title' => array_key_exists('title', $data) && $data['title'] !== null ? $this->title($data['title']) : $document->title,
                'description' => array_key_exists('description', $data) && $data['description'] !== null ? $this->memory->description($data['description']) : $document->description,
                'body' => $text,
                'file_path' => $path,
                'file_name' => $fileName,
                'mime' => mb_substr((string) $file->getMimeType(), 0, 120),
                'size' => $file->getSize(),
                'sha256' => $sha256,
                'note' => $this->note($data['note'] ?? null),
                'author' => $author,
                'author_id' => $user?->id,
            ])->save();

            return ['document' => $document->load('scope'), 'created' => $created, 'extracted' => $extracted];
        });
    }

    /** @return array{document: Document, changed: bool} */
    public function setArchived(string $address, bool $archived, string $author, ?User $user): array
    {
        return DB::transaction(function () use ($address, $archived, $author, $user) {
            $document = $this->find($address);
            $this->refuseRepository($document);

            if (($document->archived_at !== null) === $archived) {
                return ['document' => $document, 'changed' => false];
            }

            $this->keepVersion($document, $archived ? 'archive' : 'restore', $author);
            $document->fill([
                'archived_at' => $archived ? now() : null,
                'version' => $document->version + 1,
                'author' => $author,
                'author_id' => $user?->id,
            ])->save();

            return ['document' => $document, 'changed' => true];
        });
    }

    /** A slug made from a title, free in that scope. */
    public function freeSlug(string $scopeKey, string $title): string
    {
        $scope = $this->memory->scope($scopeKey);
        $base = mb_substr(Str::slug($title) ?: 'document', 0, 70);
        $slug = $base;

        for ($i = 2; Document::query()->where('scope_id', $scope->id)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Writes a document mirrored from a repository (RepositoryDocs only): a new
     * one, or a new version when the file changed there. No version check: the
     * repository is the source, nobody edits these in Mizarel.
     *
     * @param  array{scope_id: int, slug: string, title: string, description: string, repo: string, repo_path: string, repo_branch: string, repo_blob: string, repo_updated_at: mixed, nature: ?string}  $fields
     */
    public function mirror(?Document $document, array $fields, string $sourcePath, string $author): Document
    {
        $fileName = $this->fileName(basename($fields['repo_path']));
        ['text' => $text] = $this->extractor->extract($sourcePath, $fileName);

        return DB::transaction(function () use ($document, $fields, $sourcePath, $fileName, $text, $author) {
            if ($document === null) {
                $document = Document::query()->create([
                    ...collect($fields)->except('nature')->all(),
                    'kind' => 'file',
                    'body' => '',
                    'version' => 1,
                    'author' => $author,
                    'nature' => $fields['nature'],
                ]);
            } else {
                $this->keepVersion($document, $document->archived_at !== null ? 'restore' : 'update', $author);
                $document->version++;
            }

            $path = "documents/{$document->id}/v{$document->version}-{$fileName}";
            Storage::disk(self::DISK)->put($path, file_get_contents($sourcePath));

            $document->fill([
                ...collect($fields)->except(['scope_id', 'slug', 'nature'])->all(),
                'kind' => 'file',
                'body' => $text,
                'file_path' => $path,
                'file_name' => $fileName,
                'mime' => mb_substr((string) (mime_content_type($sourcePath) ?: 'application/octet-stream'), 0, 120),
                'size' => filesize($sourcePath),
                'sha256' => hash_file('sha256', $sourcePath),
                'note' => null,
                'author' => $author,
                'author_id' => null,
                'archived_at' => null,
            ]);

            if (! $document->nature_locked) {
                $document->nature = $fields['nature'];
            }

            $document->save();

            return $document->load('scope');
        });
    }

    /** A mirrored document whose file is no longer in the repository goes to the archive (RepositoryDocs only). */
    public function mirrorGone(Document $document, string $author): void
    {
        if ($document->archived_at !== null) {
            return;
        }

        DB::transaction(function () use ($document, $author) {
            $this->keepVersion($document, 'archive', $author);
            $document->fill(['archived_at' => now(), 'version' => $document->version + 1, 'author' => $author, 'author_id' => null])->save();
        });
    }

    // ---------- internals ----------

    /** A document of a repository is changed there: Mizarel only mirrors it. */
    private function refuseRepository(Document $document): void
    {
        if ($document->fromRepository()) {
            throw new HttpException(409, __(':address comes from the repository :repo and is changed there (:url): Mizarel updates it by itself every night', ['address' => $document->loadMissing('scope')->address(), 'repo' => $document->repo, 'url' => $document->repoUrl()]));
        }
    }

    private function checkVersion(Document $document, mixed $version): void
    {
        $address = $document->loadMissing('scope')->address();

        if ($version === null || $version === '') {
            throw new HttpException(409, __('the document :address already exists (version :version): read it and send it back with its version', ['address' => $address, 'version' => $document->version]));
        }

        if ((int) $version !== $document->version) {
            throw new HttpException(409, __('the document :address changed in the meantime (it is now at version :version): read it again before changing it', ['address' => $address, 'version' => $document->version]));
        }
    }

    private function keepVersion(Document $document, string $event, string $by): void
    {
        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => $document->version,
            'title' => $document->title,
            'description' => $document->description,
            'kind' => $document->kind,
            'body' => $document->body,
            'file_path' => $document->file_path,
            'file_name' => $document->file_name,
            'mime' => $document->mime,
            'size' => $document->size,
            'sha256' => $document->sha256,
            'note' => $document->note,
            'author' => $document->author,
            'author_id' => $document->author_id,
            'written_at' => $document->updated_at,
            'replaced_at' => now(),
            'replaced_by' => $by,
            'event' => $event,
        ]);
    }

    private function title(mixed $value): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $this->memory->clean($value, 'title')));

        if ($title === '' || mb_strlen($title) > 200) {
            throw new HttpException(422, __('title required (at most 200 characters)'));
        }

        return $title;
    }

    private function body(mixed $value): string
    {
        $body = rtrim($this->memory->clean($value, 'text'));

        if (trim($body) === '') {
            throw new HttpException(422, __('text required'));
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw new HttpException(422, __('document too long (at most :max characters)', ['max' => self::MAX_BODY]));
        }

        return $body;
    }

    private function note(mixed $value): ?string
    {
        $note = trim(preg_replace('/\s+/u', ' ', $this->memory->clean($value, 'note')));

        return $note === '' ? null : mb_substr($note, 0, 300);
    }

    /** The original name, without paths or characters that do not belong in a file name. */
    private function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'file';

        return mb_substr($base, 0, 120).($extension !== '' ? '.'.preg_replace('/[^a-z0-9]/', '', $extension) : '');
    }
}
