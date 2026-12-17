<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('memory_archive')]
#[Description('Archivia una voce superata di Mizarel (non si cancella: resta consultabile e si può ripristinare). Con restore=true la ripristina.')]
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
                return Response::text($restore ? 'La voce era già attiva.' : 'La voce era già archiviata.');
            }

            return Response::text(($restore ? 'Ripristinata: ' : 'Archiviata: ').$result['entry']->address().'.');
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('L\'indirizzo della voce, ambito/nome.')->required(),
            'restore' => $schema->boolean()->description('true per ripristinare una voce archiviata.'),
        ];
    }
}
