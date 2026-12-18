<?php

namespace App\Services\Memory;

use App\Models\Project;
use App\Models\Scope;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The scopes, for whoever can write (the page /scopes and the MCP tool
 * scope_save): to reorganize the entries a writer has to be able to make the
 * scope they go to, and put it under another one (one level of sub-scopes). The key never changes, because addresses use it; to
 * rename one, entries move to a new scope (memory_write with move_to) and the
 * empty one is removed. Only an empty scope can be removed, and never
 * `general` or one the repository mirror writes into.
 */
class ScopeStore
{
    /**
     * Creates the scope, or changes name, description and order of the one with that key.
     *
     * @return array{scope: Scope, created: bool, changed: bool}
     */
    public function save(array $data): array
    {
        $key = strtolower(trim((string) ($data['key'] ?? '')));

        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $key)) {
            throw new HttpException(422, __('invalid key: only lowercase letters, digits and hyphens (at most 40), for example «shop»'));
        }

        $scope = Scope::query()->where('key', $key)->first();
        $fields = [
            'name' => $this->text($data['name'] ?? $scope?->name, 'name', 120),
            'description' => $this->text($data['description'] ?? $scope?->description, 'description', 300),
            'position' => $this->position($data['position'] ?? $scope?->position ?? 100),
            'parent_id' => array_key_exists('parent', $data) ? $this->parent($key, $scope, $data['parent']) : $scope?->parent_id,
        ];

        if ($scope === null) {
            return ['scope' => Scope::query()->create(['key' => $key, ...$fields]), 'created' => true, 'changed' => true];
        }

        $changed = collect($fields)->contains(fn ($value, $field) => $value !== $scope->{$field});
        $changed && $scope->update($fields);

        return ['scope' => $scope, 'created' => false, 'changed' => $changed];
    }

    public function remove(string $key): Scope
    {
        $scope = Scope::query()->withCount(['entries', 'documents'])->where('key', strtolower(trim($key)))->first();

        if ($scope === null) {
            throw new HttpException(404, __('scope not found: :key', ['key' => $key]));
        }

        if ($scope->key === Scope::SHARED) {
            throw new HttpException(422, __('«:key» cannot be removed: it is the scope of what applies to all projects', ['key' => Scope::SHARED]));
        }

        if (Scope::query()->where('parent_id', $scope->id)->exists()) {
            throw new HttpException(409, __('the scope :key has sub-scopes: first move them under another scope or remove them', ['key' => $scope->key]));
        }

        if ($scope->entries_count + $scope->documents_count > 0) {
            throw new HttpException(409, __('the scope :key still has :entries entries and :documents documents (archived ones included): first move them to another scope', ['key' => $scope->key, 'entries' => $scope->entries_count, 'documents' => $scope->documents_count]));
        }

        $projects = Project::query()->where('scope_id', $scope->id)->orderBy('key')->pluck('key');

        if ($projects->isNotEmpty()) {
            throw new HttpException(409, __('the scope :key is the one of the projects :projects (archived ones included): first give them another scope', ['key' => $scope->key, 'projects' => $projects->implode(', ')]));
        }

        $mirrored = collect(config('mizarel.repository_docs.repositories', []))->filter(fn ($repo) => ($repo['scope'] ?? null) === $scope->key)->keys();

        if ($mirrored->isNotEmpty()) {
            throw new HttpException(409, __('the scope :key receives the documents of the repositories :repositories every night: it cannot be removed without changing the Mizarel configuration', ['key' => $scope->key, 'repositories' => $mirrored->implode(', ')]));
        }

        // Old versions of entries moved elsewhere still point here: in the history they follow the entry.
        DB::transaction(function () use ($scope) {
            DB::update('UPDATE memory_entry_versions SET scope_id = (SELECT scope_id FROM memory_entries WHERE memory_entries.id = memory_entry_versions.memory_entry_id) WHERE scope_id = ?', [$scope->id]);
            $scope->delete();
        });

        return $scope;
    }

    /**
     * The scope it goes under: one level only, so the parent is a top scope
     * and a scope with sub-scopes stays on top. `general` is neither.
     */
    private function parent(string $key, ?Scope $scope, mixed $parentKey): ?int
    {
        $parentKey = strtolower(trim((string) $parentKey));

        if ($parentKey === '') {
            return null;
        }

        $parent = Scope::query()->where('key', $parentKey)->first();

        if ($parent === null) {
            throw new HttpException(422, __('parent scope not found: :key', ['key' => $parentKey]));
        }

        if ($parent->key === $key) {
            throw new HttpException(422, __('a scope cannot be under itself'));
        }

        if ($key === Scope::SHARED || $parent->key === Scope::SHARED) {
            throw new HttpException(422, __('«:key» has no sub-scopes and does not go under another scope', ['key' => Scope::SHARED]));
        }

        if ($parent->parent_id !== null) {
            throw new HttpException(422, __(':key is already a sub-scope: sub-scopes have one level only', ['key' => $parent->key]));
        }

        if ($scope !== null && Scope::query()->where('parent_id', $scope->id)->exists()) {
            throw new HttpException(422, __(':key has sub-scopes: it cannot go under another scope', ['key' => $key]));
        }

        return $parent->id;
    }

    private function text(mixed $value, string $field, int $max): string
    {
        $value = trim(preg_replace('/\s+/', ' ', (string) $value));

        if ($value === '') {
            throw new HttpException(422, __(':field required', ['field' => __($field)]));
        }

        if (mb_strlen($value) > $max) {
            throw new HttpException(422, __(':field too long (at most :max characters)', ['field' => __($field), 'max' => $max]));
        }

        return $value;
    }

    private function position(mixed $value): int
    {
        if (! is_numeric($value) || (int) $value < 0 || (int) $value > 65535) {
            throw new HttpException(422, __('invalid position: a number from 0 to 65535'));
        }

        return (int) $value;
    }
}
