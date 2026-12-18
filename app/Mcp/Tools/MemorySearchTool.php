<?php

namespace App\Mcp\Tools;

use App\Models\MemoryEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('memory_search')]
#[Description('Searches the Mizarel entries (address, description and text). Without text it lists all the entries, optionally of one scope only. Use it before writing, so you do not create duplicates.')]
#[IsReadOnly]
class MemorySearchTool extends MizarelTool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:200'],
            'scope' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', 'in:'.implode(',', MemoryEntry::TYPES)],
            'archived' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated) {
            $entries = $this->store->list([
                'q' => $validated['query'] ?? null,
                'scope' => $validated['scope'] ?? null,
                'type' => $validated['type'] ?? null,
                'archived' => $validated['archived'] ?? false,
            ]);

            if ($entries->isEmpty()) {
                return Response::text('No entries found.');
            }

            return Response::text($entries->count()." entries:\n".$entries->map(fn (MemoryEntry $entry) => $this->entryLine($entry))->implode("\n"));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('The text to search for. Empty: all the entries.'),
            'scope' => $schema->string()->description('Only the entries of this scope (for example «backend»).'),
            'type' => $schema->string()->enum(MemoryEntry::TYPES)->description('Only the entries of this type.'),
            'archived' => $schema->boolean()->description('true: search the archived entries instead of the active ones.'),
        ];
    }
}
