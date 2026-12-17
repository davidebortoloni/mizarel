<?php

namespace App\Mcp\Tools;

use App\Services\Documents\DocumentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('doc_archive')]
#[Description('Archivia un documento superato di Mizarel (non si cancella: resta consultabile e si può ripristinare). Con restore=true lo ripristina.')]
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
                return Response::text($restore ? 'Il documento era già attivo.' : 'Il documento era già archiviato.');
            }

            return Response::text(($restore ? 'Ripristinato: ' : 'Archiviato: ').$result['document']->address().'.');
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('L\'indirizzo del documento, ambito/nome.')->required(),
            'restore' => $schema->boolean()->description('true per ripristinare un documento archiviato.'),
        ];
    }
}
