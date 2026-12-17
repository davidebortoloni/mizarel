<?php

namespace App\Services\Memory;

use App\Models\Scope;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The scopes, for whoever can write (the page /ambiti and the MCP tool
 * scope_save): to reorganize the entries a writer has to be able to make the
 * scope they go to, and put it under another one (one level of sub-scopes). The key never changes, because addresses use it; to
 * rename one, entries move to a new scope (memory_write with move_to) and the
 * empty one is removed. Only an empty scope can be removed, and never
 * `comune` or one the repository mirror writes into.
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
            throw new HttpException(422, 'chiave non valida: solo minuscole, cifre e trattini (massimo 40), per esempio «shop»');
        }

        $scope = Scope::query()->where('key', $key)->first();
        $fields = [
            'name' => $this->text($data['name'] ?? $scope?->name, 'nome', 120),
            'description' => $this->text($data['description'] ?? $scope?->description, 'descrizione', 300),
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
            throw new HttpException(404, "ambito inesistente: {$key}");
        }

        if ($scope->key === Scope::SHARED) {
            throw new HttpException(422, "«comune» non si toglie: è l'ambito di quello che vale per tutti i progetti");
        }

        if (Scope::query()->where('parent_id', $scope->id)->exists()) {
            throw new HttpException(409, "l'ambito {$scope->key} ha dei sottoambiti: prima vanno spostati sotto un altro ambito o tolti");
        }

        if ($scope->entries_count + $scope->documents_count > 0) {
            throw new HttpException(409, "l'ambito {$scope->key} ha ancora {$scope->entries_count} voci e {$scope->documents_count} documenti (anche archiviati): prima vanno spostati in un altro ambito");
        }

        $mirrored = collect(config('mizarel.repository_docs.repositories', []))->filter(fn ($repo) => ($repo['scope'] ?? null) === $scope->key)->keys();

        if ($mirrored->isNotEmpty()) {
            throw new HttpException(409, "l'ambito {$scope->key} riceve ogni notte i documenti dei repository {$mirrored->implode(', ')}: non si toglie senza cambiare la configurazione di Mizarel");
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
     * and a scope with sub-scopes stays on top. `comune` is neither.
     */
    private function parent(string $key, ?Scope $scope, mixed $parentKey): ?int
    {
        $parentKey = strtolower(trim((string) $parentKey));

        if ($parentKey === '') {
            return null;
        }

        $parent = Scope::query()->where('key', $parentKey)->first();

        if ($parent === null) {
            throw new HttpException(422, "ambito padre inesistente: {$parentKey}");
        }

        if ($parent->key === $key) {
            throw new HttpException(422, 'un ambito non può stare sotto sé stesso');
        }

        if ($key === Scope::SHARED || $parent->key === Scope::SHARED) {
            throw new HttpException(422, '«comune» non ha sottoambiti e non sta sotto un altro ambito');
        }

        if ($parent->parent_id !== null) {
            throw new HttpException(422, "{$parent->key} è già un sottoambito: i sottoambiti hanno un livello solo");
        }

        if ($scope !== null && Scope::query()->where('parent_id', $scope->id)->exists()) {
            throw new HttpException(422, "{$key} ha dei sottoambiti: non può finire sotto un altro ambito");
        }

        return $parent->id;
    }

    private function text(mixed $value, string $field, int $max): string
    {
        $value = trim(preg_replace('/\s+/', ' ', (string) $value));

        if ($value === '') {
            throw new HttpException(422, "{$field} obbligatorio");
        }

        if (mb_strlen($value) > $max) {
            throw new HttpException(422, "{$field} troppo lungo (massimo {$max} caratteri)");
        }

        return $value;
    }

    private function position(mixed $value): int
    {
        if (! is_numeric($value) || (int) $value < 0 || (int) $value > 65535) {
            throw new HttpException(422, 'ordine non valido: un numero da 0 a 65535');
        }

        return (int) $value;
    }
}
