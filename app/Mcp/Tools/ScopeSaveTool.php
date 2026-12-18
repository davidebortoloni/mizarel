<?php

namespace App\Mcp\Tools;

use App\Services\Memory\ScopeStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('scope_save')]
#[Description('Creates a Mizarel scope, or changes its name, description, order and parent scope; with remove=true it removes an empty scope. Sub-scopes have one level only: the parent (for example «platform») holds what applies to all its sub-scopes (backend, importer…), and searching the parent also finds their entries. The key cannot be changed (it is in the addresses): to rename a scope, create a new one, move the entries there with memory_write and move_to, then remove the empty one.')]
class ScopeSaveTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request, ScopeStore $scopes): Response
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'position' => ['nullable', 'integer'],
            'parent' => ['nullable', 'string', 'max:40'],
            'remove' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated, $scopes) {
            if (! empty($validated['remove'])) {
                $scope = $scopes->remove($validated['key']);

                return Response::text("Scope {$scope->key} removed.");
            }

            // `parent` given empty takes the scope back to the top; left out, it stays where it is.
            $result = $scopes->save(array_filter($validated, fn ($value, $field) => $value !== null || $field === 'parent' && array_key_exists('parent', $validated), ARRAY_FILTER_USE_BOTH));
            $scope = $result['scope']->load('parent');
            $what = $result['created'] ? 'Created' : ($result['changed'] ? 'Updated' : 'No changes');
            $under = $scope->parent ? " under {$scope->parent->key}" : '';

            return Response::text("{$what}: scope {$scope->key}{$under} («{$scope->name}»): {$scope->description}");
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('The key of the scope: lowercase letters, digits and hyphens, for example «shop».')->required(),
            'name' => $schema->string()->description('The human-readable name. Required for a new scope.'),
            'description' => $schema->string()->description('One line saying what goes in it. Required for a new scope.'),
            'position' => $schema->integer()->description('The order in the lists (lower comes first).'),
            'parent' => $schema->string()->description('The key of the parent scope, to make it a sub-scope (one level only). Empty: it goes back to being a top-level scope. Left out: it stays where it is.'),
            'remove' => $schema->boolean()->description('true to remove the scope: only if it is empty and has no sub-scopes.'),
        ];
    }
}
