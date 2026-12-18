<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('memory_read')]
#[Description('Reads a whole Mizarel entry, with its version (needed to change it). The address is scope/name, for example «general/code-style». With history=true it also shows the previous versions.')]
#[IsReadOnly]
class MemoryReadTool extends MizarelTool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:130'],
            'history' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated) {
            if (empty($validated['history'])) {
                return Response::text($this->renderEntry($this->store->find($validated['address'])));
            }

            [$entry, $versions] = $this->store->history($validated['address']);

            $older = $versions->map(fn ($version) => "--- version {$version->version}, written by {$version->author}, replaced on "
                .$version->replaced_at?->timezone(config('mizarel.timezone'))->format('Y-m-d H:i')." by {$version->replaced_by} ({$version->event})\n{$version->body}");

            return Response::text($this->renderEntry($entry)."\n\n=== Previous versions ===\n".($older->isEmpty() ? 'none' : $older->implode("\n\n")));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('The address of the entry, scope/name: for example «backend/commit-with-ticket-id».')->required(),
            'history' => $schema->boolean()->description('true: the previous versions too.'),
        ];
    }
}
