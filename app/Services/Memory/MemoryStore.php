<?php

namespace App\Services\Memory;

use App\Models\MemoryEntry;
use App\Models\MemoryEntryVersion;
use App\Models\Scope;
use App\Models\User;
use App\Support\FullText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The shared memory of the team: the one place where entries are read and
 * written, by the web pages and by the MCP server the agents connect to.
 *
 * An entry is addressed as `scope/name` (`general/code-style`,
 * `backend/commit-with-ticket-id`). The rules:
 *
 * - CHANGING AN EXISTING ENTRY NEEDS THE VERSION THAT WAS READ. If someone else
 *   changed it in the meantime the answer is 409 and nothing is touched: two
 *   agents writing at the same time must not overwrite each other in silence.
 *   Appending a paragraph is the exception, because it cannot lose anything.
 * - EVERY CHANGE KEEPS THE VERSION BEFORE in `memory_entry_versions`, with who
 *   replaced it and how (update, append, archive, restore).
 * - ENTRIES ARE ARCHIVED, NOT DELETED. `delete()` exists for the rare case
 *   when something must disappear for good, and asks for the address twice.
 *
 * The messages of the errors go through __(): people read them in their
 * language, agents in English (the MCP endpoint runs in English). They are
 * read by the agents and by the team, and they tell them what to do next.
 */
class MemoryStore
{
    public const MAX_BODY = 200_000;

    public const MAX_DESCRIPTION = 300;

    public const NAME_PATTERN = '/^[a-z0-9][a-z0-9-]{0,79}$/';

    /**
     * The entries, without the body unless asked.
     *
     * Filters: `scope` (key, its sub-scopes included), `type`, `q` (in name, description and body),
     * `archived` (only the archived ones instead of the active ones),
     * `author_id`. `body`: `none` (default) or `all`.
     *
     * With `q` the full-text index comes first (every word, by relevance); if it
     * finds nothing, a plain LIKE on the whole text, which also finds pieces of
     * words and symbols («.env», «#2754»).
     */
    public function list(array $filters = []): Collection
    {
        $scope = ! empty($filters['scope']) ? $this->scope($filters['scope']) : null;
        $q = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 200);

        $query = MemoryEntry::query()
            ->with('scope')
            ->when(! empty($filters['archived']), fn ($q) => $q->whereNotNull('memory_entries.archived_at'), fn ($q) => $q->whereNull('memory_entries.archived_at'))
            ->when($scope !== null, fn ($q) => $q->whereIn('memory_entries.scope_id', $scope->withChildrenIds()))
            ->when(! empty($filters['type']), fn ($q) => $q->where('memory_entries.type', $this->type($filters['type'])))
            ->when(! empty($filters['author_id']), fn ($q) => $q->where('memory_entries.author_id', (int) $filters['author_id']))
            ->join('scopes', 'scopes.id', '=', 'memory_entries.scope_id')
            ->orderBy('scopes.position')
            ->orderByDesc('memory_entries.always')
            ->orderBy('memory_entries.position')
            ->orderBy('memory_entries.name')
            ->select('memory_entries.*');

        $entries = null;

        if ($q !== '') {
            $ranked = clone $query;
            $entries = FullText::apply($ranked, 'memory_entries', $q) ? $ranked->get() : null;

            if ($entries === null || $entries->isEmpty()) {
                $needle = '%'.addcslashes($q, '\\%_').'%';
                $entries = $query->where(fn ($w) => $w->whereRaw("memory_entries.name like ? escape '\\'", [$needle])
                    ->orWhereRaw("memory_entries.description like ? escape '\\'", [$needle])
                    ->orWhereRaw("memory_entries.body like ? escape '\\'", [$needle]))->get();
            }
        }

        $entries ??= $query->get();

        if (($filters['body'] ?? 'none') === 'all') {
            return $entries;
        }

        return $entries->each(fn (MemoryEntry $entry) => $entry->setAttribute('length', mb_strlen($entry->body))->makeHidden('body'));
    }

    public function find(string $address): MemoryEntry
    {
        [$scope, $name] = $this->address($address);

        $entry = MemoryEntry::query()->with('scope')->where('scope_id', $scope->id)->where('name', $name)->first();

        if ($entry === null) {
            throw new HttpException(404, __('entry not found: :address', ['address' => "{$scope->key}/{$name}"]));
        }

        return $entry;
    }

    /** The previous versions of an entry, most recent first. */
    public function history(string $address): array
    {
        $entry = $this->find($address);

        return [$entry, $entry->versions()->get()];
    }

    /**
     * Creates an entry, or changes the one at that address.
     *
     * `$data['address']` is `scope/name`. To change an existing entry `version`
     * must be the one that was read (otherwise 409). `move_to` moves it to
     * another address. Fields that are not in `$data` keep their value. Returns
     * the entry and what happened: `created`, `changed` (false when nothing
     * differs, so a repeated write is harmless).
     *
     * @return array{entry: MemoryEntry, created: bool, changed: bool}
     */
    public function save(array $data, string $author, ?User $user): array
    {
        [$scope, $name] = $this->address($data['address'] ?? '', strict: true);

        return DB::transaction(function () use ($data, $scope, $name, $author, $user) {
            $entry = MemoryEntry::query()->where('scope_id', $scope->id)->where('name', $name)->lockForUpdate()->first();

            if ($entry === null) {
                $entry = MemoryEntry::query()->create([
                    'scope_id' => $scope->id,
                    'name' => $name,
                    'type' => $this->type($data['type'] ?? null),
                    'description' => $this->description($data['description'] ?? null),
                    'body' => $this->body($data['body'] ?? ''),
                    'always' => (bool) ($data['always'] ?? false),
                    'position' => $this->position($data['position'] ?? null),
                    'version' => 1,
                    'author' => $author,
                    'author_id' => $user?->id,
                ]);

                return ['entry' => $entry->load('scope'), 'created' => true, 'changed' => true];
            }

            $this->checkVersion($entry, $scope, $data['version'] ?? null);

            [$nextScope, $nextName] = ! empty($data['move_to'])
                ? $this->address($data['move_to'], strict: true)
                : [$scope, $entry->name];

            $next = [
                'scope_id' => $nextScope->id,
                'name' => $nextName,
                'type' => array_key_exists('type', $data) ? $this->type($data['type']) : $entry->type,
                'description' => array_key_exists('description', $data) ? $this->description($data['description']) : $entry->description,
                'body' => array_key_exists('body', $data) ? $this->body($data['body']) : $entry->body,
                'always' => array_key_exists('always', $data) ? (bool) $data['always'] : $entry->always,
                'position' => array_key_exists('position', $data) ? $this->position($data['position']) : $entry->position,
            ];

            if (collect($next)->every(fn ($value, $key) => $value === $entry->{$key})) {
                return ['entry' => $entry->load('scope'), 'created' => false, 'changed' => false];
            }

            if (($next['scope_id'] !== $entry->scope_id || $next['name'] !== $entry->name)
                && MemoryEntry::query()->where('scope_id', $next['scope_id'])->where('name', $next['name'])->exists()) {
                throw new HttpException(409, __('an entry :address already exists', ['address' => "{$nextScope->key}/{$nextName}"]));
            }

            $this->keepVersion($entry, 'update', $author);
            $entry->fill([...$next, 'version' => $entry->version + 1, 'author' => $author, 'author_id' => $user?->id])->save();

            return ['entry' => $entry->load('scope'), 'created' => false, 'changed' => true];
        });
    }

    /** Adds a paragraph at the end of an entry. No version needed: it cannot lose anything. */
    public function append(string $address, mixed $text, string $author, ?User $user): MemoryEntry
    {
        $piece = $this->body($text);

        return DB::transaction(function () use ($address, $piece, $author, $user) {
            $entry = $this->lockedEntry($address);

            if ($entry->archived_at !== null) {
                throw new HttpException(409, __('the entry :address is archived: restore it first', ['address' => $entry->address()]));
            }

            $body = ($entry->body !== '' ? $entry->body."\n\n" : '').$piece;

            if (mb_strlen($body) > self::MAX_BODY) {
                throw new HttpException(422, __('the entry would become too long: split it'));
            }

            $this->keepVersion($entry, 'append', $author);
            $entry->fill(['body' => $body, 'version' => $entry->version + 1, 'author' => $author, 'author_id' => $user?->id])->save();

            return $entry;
        });
    }

    /** @return array{entry: MemoryEntry, changed: bool} */
    public function setArchived(string $address, bool $archived, string $author, ?User $user): array
    {
        return DB::transaction(function () use ($address, $archived, $author, $user) {
            $entry = $this->lockedEntry($address);

            if (($entry->archived_at !== null) === $archived) {
                return ['entry' => $entry, 'changed' => false];
            }

            $this->keepVersion($entry, $archived ? 'archive' : 'restore', $author);
            $entry->fill([
                'archived_at' => $archived ? now() : null,
                'version' => $entry->version + 1,
                'author' => $author,
                'author_id' => $user?->id,
            ])->save();

            return ['entry' => $entry, 'changed' => true];
        });
    }

    /**
     * Someone checked the entry and it is still true: noted without a new
     * version, since the text did not change. Takes it out of «To review».
     */
    public function confirm(string $address, string $by): MemoryEntry
    {
        $entry = $this->find($address);
        $entry->timestamps = false;
        $entry->forceFill(['reviewed_at' => now(), 'reviewed_by' => $by])->save();

        return $entry;
    }

    /**
     * Deletes an entry for good, with all its versions.
     *
     * Only for what has to disappear completely (a password written by
     * mistake): the normal way is to archive. `$confirm` must repeat the
     * address, so it cannot happen by mistake.
     *
     * @return array{address: string, versions: int}
     */
    public function delete(string $address, mixed $confirm): array
    {
        $entry = $this->find($address);

        if (strtolower(trim((string) $confirm)) !== $entry->address()) {
            throw new HttpException(422, __('to really delete it, the confirmation must equal the address «:address»', ['address' => $entry->address()]));
        }

        $versions = $entry->versions()->count();
        $address = $entry->address();
        $entry->delete();

        return ['address' => $address, 'versions' => $versions];
    }

    // ---------- shared helpers (also used by DocumentStore) ----------

    /**
     * How an author is written: the label of the client, then who holds the
     * key. «agent (Mario Rossi)», or just the name from the web pages.
     */
    public function author(?string $label, ?User $user): string
    {
        $label = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $label)), 0, 80);
        $who = $user?->name ?: 'system';

        return $label !== '' ? "{$label} ({$who})" : $who;
    }

    public function scope(string $key): Scope
    {
        $scope = Scope::query()->where('key', strtolower(trim($key)))->first();

        if ($scope === null) {
            throw new HttpException(404, __('scope not found: :key (the scopes: :scopes)', ['key' => $key, 'scopes' => Scope::query()->orderBy('position')->pluck('key')->implode(', ')]));
        }

        return $scope;
    }

    /**
     * Splits `scope/name`. With `$strict` the name must be valid for a new
     * entry; without it, it is only normalized for a lookup.
     *
     * @return array{0: Scope, 1: string}
     */
    public function address(string $address, bool $strict = false): array
    {
        $address = strtolower(trim($address));

        if (! str_contains($address, '/')) {
            throw new HttpException(422, __('invalid address «:address»: use scope/name, for example «general/code-style»', ['address' => $address]));
        }

        [$key, $name] = explode('/', $address, 2);
        $scope = $this->scope($key);

        if ($strict && preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new HttpException(422, __('invalid name: only lowercase letters, digits and hyphens (at most 80), for example «general/code-style»'));
        }

        return [$scope, $name];
    }

    public function clean(mixed $value, string $field): string
    {
        if ($value !== null && ! is_string($value)) {
            throw new HttpException(422, __(':field must be text', ['field' => __($field)]));
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    }

    public function description(mixed $value): string
    {
        $description = trim(preg_replace('/\s+/u', ' ', $this->clean($value, 'description')));

        if ($description === '') {
            throw new HttpException(422, __('description required: one line saying what it is about'));
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw new HttpException(422, __('description too long (at most :max characters)', ['max' => self::MAX_DESCRIPTION]));
        }

        return $description;
    }

    // ---------- internals ----------

    private function lockedEntry(string $address): MemoryEntry
    {
        [$scope, $name] = $this->address($address);

        $entry = MemoryEntry::query()->with('scope')->where('scope_id', $scope->id)->where('name', $name)->lockForUpdate()->first();

        if ($entry === null) {
            throw new HttpException(404, __('entry not found: :address', ['address' => "{$scope->key}/{$name}"]));
        }

        return $entry;
    }

    private function checkVersion(MemoryEntry $entry, Scope $scope, mixed $version): void
    {
        $address = "{$scope->key}/{$entry->name}";

        if ($version === null || $version === '') {
            throw new HttpException(409, __('the entry :address already exists (version :version): read it and send it back with its version, or append a paragraph at the end', ['address' => $address, 'version' => $entry->version]));
        }

        if ((int) $version !== $entry->version) {
            throw new HttpException(409, __('the entry :address changed in the meantime (it is now at version :version): read it again before changing it', ['address' => $address, 'version' => $entry->version]));
        }
    }

    private function keepVersion(MemoryEntry $entry, string $event, string $by): void
    {
        MemoryEntryVersion::query()->create([
            'memory_entry_id' => $entry->id,
            'version' => $entry->version,
            'scope_id' => $entry->scope_id,
            'name' => $entry->name,
            'type' => $entry->type,
            'description' => $entry->description,
            'body' => $entry->body,
            'always' => $entry->always,
            'author' => $entry->author,
            'author_id' => $entry->author_id,
            'written_at' => $entry->updated_at,
            'replaced_at' => now(),
            'replaced_by' => $by,
            'event' => $event,
        ]);
    }

    private function type(mixed $value): string
    {
        $type = strtolower(trim((string) $value));

        if (! in_array($type, MemoryEntry::TYPES, true)) {
            throw new HttpException(422, __('invalid type: one of :types', ['types' => implode(', ', MemoryEntry::TYPES)]));
        }

        return $type;
    }

    private function body(mixed $value): string
    {
        $body = preg_replace('/^\s*\n/u', '', rtrim($this->clean($value, 'text')));

        if (trim($body) === '') {
            throw new HttpException(422, __('text required'));
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw new HttpException(422, __('text too long (at most :max characters): split it into several entries or make it a document', ['max' => self::MAX_BODY]));
        }

        return $body;
    }

    private function position(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 100;
        }

        if (! is_numeric($value) || (int) $value < 0 || (int) $value > 65535) {
            throw new HttpException(422, __('invalid position'));
        }

        return (int) $value;
    }
}
