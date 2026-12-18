<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('memory_archive')]
#[Description('Archives an outdated Mizarel entry (it is not deleted: it can still be consulted and can be restored). With restore=true it restores it.')]
class MemoryArchiveTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:130'],
            'restore' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $restore = ! empty($validated['restore']);
            $result = $this->store->setArchived($validated['address'], ! $restore, $this->author($request->user()), $request->user());

            if (! $result['changed']) {
                return Response::text($restore ? 'The entry was already active.' : 'The entry was already archived.');
            }

            return Response::text(($restore ? 'Restored: ' : 'Archived: ').$result['entry']->address().'.');
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('The address of the entry, scope/name.')->required(),
            'restore' => $schema->boolean()->description('true to restore an archived entry.'),
        ];
    }
}
