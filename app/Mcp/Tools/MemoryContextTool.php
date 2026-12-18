<?php

namespace App\Mcp\Tools;

use App\Services\Memory\MemoryContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('memory_context')]
#[Description('The starting point of Mizarel, the shared memory of the development team: how it works, the entries to always know, the open tasks of your person, and the index of the entries and documents of the scope (the other scopes only counted). Call it once at the start of a work conversation, with the scope of the project (for example backend, media, frontend) if you know it.')]
#[IsReadOnly]
class MemoryContextTool extends MizarelTool
{
    public function handle(Request $request, MemoryContext $context): Response
    {
        $validated = $request->validate(['scope' => ['nullable', 'string', 'max:40']]);

        return $this->safely(function () use ($validated, $context, $request) {
            $scope = $validated['scope'] ?? null;

            if ($scope !== null && $scope !== '') {
                $this->store->scope($scope);
            }

            return Response::text($context->build(MemoryContext::DEFAULT_BUDGET, $scope ?: null, $request->user()));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->description('The scope of the project you are working on (for example «backend»): full index of that one and of «general». Empty: everything, as long as it fits.'),
        ];
    }
}
