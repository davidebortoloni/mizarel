<?php

namespace App\Mcp\Tools;

use App\Services\Documents\DocumentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('doc_archive')]
#[Description('Archives an outdated Mizarel document (it is not deleted: it can still be consulted and can be restored). With restore=true it restores it.')]
class DocArchiveTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request, DocumentStore $documents): Response
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:130'],
            'restore' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($request, $validated, $documents) {
            $restore = ! empty($validated['restore']);
            $result = $documents->setArchived($validated['address'], ! $restore, $this->author($request->user()), $request->user());

            if (! $result['changed']) {
                return Response::text($restore ? 'The document was already active.' : 'The document was already archived.');
            }

            return Response::text(($restore ? 'Restored: ' : 'Archived: ').$result['document']->address().'.');
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('The address of the document, scope/name.')->required(),
            'restore' => $schema->boolean()->description('true to restore an archived document.'),
        ];
    }
}
