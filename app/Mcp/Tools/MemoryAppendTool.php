<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('memory_append')]
#[Description('Aggiunge un paragrafo in fondo a una voce di Mizarel che esiste, senza riscriverla e senza bisogno della versione. Comodo per aggiornare lo stato di un lavoro («16/12/2026: ...»).')]
class MemoryAppendTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:130'],
            'body' => ['required', 'string'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $entry = $this->store->append($validated['address'], $validated['body'], $this->author($request->user()), $request->user());

            return Response::text("Aggiunto a {$entry->address()}, ora alla versione {$entry->version}.");
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('L\'indirizzo della voce, ambito/nome.')->required(),
            'body' => $schema->string()->description('Il paragrafo da aggiungere, in Markdown, con la data.')->required(),
        ];
    }
}
