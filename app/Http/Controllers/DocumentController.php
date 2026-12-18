<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\Task;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\RepositoryDocs;
use App\Services\Memory\MemoryStore;
use App\Services\Tasks\TaskStore;
use App\Support\CsvTable;
use App\Support\DocumentView;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** The pages of the documents: list, a document with its versions, writing and uploading. */
class DocumentController extends Controller
{
    /** For files served from Mizarel's origin: no scripts, no plugins, no requests, a unique origin. */
    private const SANDBOX = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";

    public function __construct(
        private readonly DocumentStore $documents,
        private readonly MemoryStore $memory,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'scope' => ['nullable', 'string', 'max:40'],
            'archived' => ['nullable', 'boolean'],
        ]);

        $q = trim((string) ($filters['q'] ?? ''));

        return Inertia::render('documents/Index', [
            'documents' => $this->documents->list($filters)
                ->map(fn (Document $document) => Present::document($document, $q !== '' ? SearchController::snippet($document->body, $q) : null))
                ->values(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'scope' => $filters['scope'] ?? '',
                'archived' => ! empty($filters['archived']),
            ],
        ]);
    }

    public function show(string $scope, string $slug): InertiaResponse
    {
        $document = $this->documents->find("{$scope}/{$slug}");
        $needle = '%'.addcslashes($document->address(), '\\%_').'%';

        return Inertia::render('documents/Show', [
            'document' => Present::documentFull($document),
            'versions' => $document->versions()->get()->map(fn (DocumentVersion $version) => Present::documentVersion($document, $version))->values(),
            'citedBy' => [
                ...MemoryEntry::query()->active()->with('scope')->whereRaw("body like ? escape '\\'", [$needle])->get()
                    ->map(fn ($entry) => ['address' => $entry->address(), 'title' => $entry->description, 'kind' => 'entry', 'url' => route('memory.show', [$entry->scope->key, $entry->name])]),
                ...app(TaskStore::class)->mentioning($document->address())
                    ->map(fn (Task $task) => ['address' => $task->address(), 'title' => $task->title, 'kind' => 'task', 'url' => route('tasks.show', $task->address())]),
            ],
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        return Inertia::render('documents/Form', [
            'document' => null,
            'scope' => (string) $request->query('scope', Scope::SHARED),
            'mode' => $request->query('mode') === 'file' ? 'file' : 'text',
            'maxUploadMb' => intdiv(DocumentStore::MAX_UPLOAD_KB, 1024),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'scope' => ['required', 'string', 'max:40'],
            'slug' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:300'],
            'mode' => ['required', 'in:text,file'],
            'body' => ['required_if:mode,text', 'nullable', 'string'],
            'file' => ['required_if:mode,file', 'nullable', 'file', 'max:'.DocumentStore::MAX_UPLOAD_KB],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        return $this->attempt(function () use ($request, $data) {
            $slug = trim((string) ($data['slug'] ?? '')) !== '' ? strtolower(trim($data['slug'])) : $this->documents->freeSlug($data['scope'], $data['title']);

            if (Document::query()->where('scope_id', $this->memory->scope($data['scope'])->id)->where('slug', $slug)->exists()) {
                return back()->withInput()->withErrors(['slug' => __('A document with this address already exists.')]);
            }

            $fields = ['address' => "{$data['scope']}/{$slug}", 'title' => $data['title'], 'description' => $data['description'], 'note' => $data['note'] ?? null];
            $author = $this->memory->author(null, $request->user());

            if ($data['mode'] === 'file') {
                $result = $this->documents->saveFile($fields, $request->file('file'), $author, $request->user());
                $status = $result['extracted'] ? __('Document uploaded.') : __('Document uploaded, but no text could be extracted from this file: agents will only see the title and description.');
            } else {
                $result = $this->documents->saveText([...$fields, 'body' => $data['body']], $author, $request->user());
                $status = __('Document created.');
            }

            return redirect()->route('documents.show', [$result['document']->scope->key, $result['document']->slug])->with('status', $status);
        });
    }

    public function edit(string $scope, string $slug): InertiaResponse|Response
    {
        $document = $this->documents->find("{$scope}/{$slug}");

        // A document of a repository is changed there.
        if ($document->fromRepository()) {
            $url = $document->repoUrl();

            return $url ? Inertia::location($url) : redirect()->route('documents.show', [$scope, $slug]);
        }

        return Inertia::render('documents/Form', [
            'document' => Present::documentFull($document),
            'scope' => $scope,
            'mode' => $document->kind,
            'maxUploadMb' => intdiv(DocumentStore::MAX_UPLOAD_KB, 1024),
        ]);
    }

    /** A new version: new text for a text document, a new file for an uploaded one. */
    public function update(Request $request, string $scope, string $slug): Response
    {
        $document = $this->documents->find("{$scope}/{$slug}");

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:300'],
            'body' => [$document->kind === 'text' ? 'required' : 'nullable', 'string'],
            'file' => ['nullable', 'file', 'max:'.DocumentStore::MAX_UPLOAD_KB],
            'note' => ['nullable', 'string', 'max:300'],
            'version' => ['required', 'integer'],
        ]);

        return $this->attempt(function () use ($request, $data, $document, $scope, $slug) {
            $fields = ['address' => "{$scope}/{$slug}", 'title' => $data['title'], 'description' => $data['description'], 'note' => $data['note'] ?? null, 'version' => $data['version']];
            $author = $this->memory->author(null, $request->user());

            if ($document->kind === 'file') {
                if (! $request->hasFile('file')) {
                    return back()->withInput()->withErrors(['file' => __('Choose the file for the new version.')]);
                }

                $this->documents->saveFile($fields, $request->file('file'), $author, $request->user());
            } else {
                $this->documents->saveText([...$fields, 'body' => $data['body']], $author, $request->user());
            }

            return redirect()->route('documents.show', [$scope, $slug])->with('status', __('New version saved.'));
        });
    }

    public function download(Request $request, string $scope, string $slug): Response
    {
        $document = $this->documents->find("{$scope}/{$slug}");
        $source = $document;

        if ($request->filled('version') && (int) $request->query('version') !== $document->version) {
            $source = DocumentVersion::query()->where('document_id', $document->id)->where('version', (int) $request->query('version'))->firstOrFail();
        }

        abort_if($source->file_path === null || ! Storage::disk(DocumentStore::DISK)->exists($source->file_path), 404);

        // Always a download, and even if a browser showed it, it could not run anything in Mizarel's origin.
        return Storage::disk(DocumentStore::DISK)->download($source->file_path, $source->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => self::SANDBOX,
        ]);
    }

    /**
     * A PDF or a picture served for the browser to show inside the page. Only
     * those types, with the content type taken from the extension (never from
     * the upload), so nothing else can run in the page's origin.
     */
    public function inline(string $scope, string $slug): Response
    {
        $document = $this->documents->find("{$scope}/{$slug}");
        $mime = DocumentView::inlineMime($document);

        abort_if($mime === null || $document->file_path === null || ! Storage::disk(DocumentStore::DISK)->exists($document->file_path), 404);

        // Pictures also get the sandbox policy; a PDF cannot (browsers refuse to open their PDF
        // viewer in a sandboxed document), it is left to the viewer, which runs apart from the page.
        return Storage::disk(DocumentStore::DISK)->response($document->file_path, $document->file_name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            ...($mime === 'application/pdf' ? [] : ['Content-Security-Policy' => self::SANDBOX]),
        ], 'inline');
    }

    /**
     * What a document of a repository is (analysis, guide, report), when the
     * rule that guessed it from its name got it wrong. Once set here, the
     * nightly mirror keeps it.
     */
    public function nature(Request $request, string $scope, string $slug): Response
    {
        $document = $this->documents->find("{$scope}/{$slug}");
        abort_unless($document->fromRepository(), 404);

        $data = $request->validate(['nature' => ['nullable', 'in:'.implode(',', Document::NATURES)]]);
        $document->timestamps = false;
        $document->forceFill(['nature' => $data['nature'] ?? null, 'nature_locked' => true])->save();

        return back()->with('status', __('Document type saved: :type.', ['type' => RepositoryDocs::natureLabel($document->nature)]));
    }

    /** A page of rows of a CSV or TSV, filtered over the whole file: the table view of the document page. */
    public function rows(Request $request, string $scope, string $slug): JsonResponse
    {
        $document = $this->documents->find("{$scope}/{$slug}");
        abort_unless(CsvTable::supports($document), 404);

        $query = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(CsvTable::page($document, (string) ($query['q'] ?? ''), (int) ($query['page'] ?? 1)));
    }

    public function archive(Request $request, string $scope, string $slug): Response
    {
        $restore = $request->boolean('restore');

        return $this->attempt(function () use ($request, $scope, $slug, $restore) {
            $this->documents->setArchived("{$scope}/{$slug}", ! $restore, $this->memory->author(null, $request->user()), $request->user());

            return redirect()->route('documents.show', [$scope, $slug])->with('status', $restore ? __('Document restored.') : __('Document archived.'));
        });
    }
}
