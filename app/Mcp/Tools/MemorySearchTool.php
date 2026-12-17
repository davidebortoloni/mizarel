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
#[Description('Cerca fra le voci di Mizarel (indirizzo, descrizione e testo). Senza testo elenca tutte le voci, anche solo di un ambito. Usalo prima di scrivere, per non creare doppioni.')]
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
                return Response::text('Nessuna voce trovata.');
            }

            return Response::text($entries->count()." voci:\n".$entries->map(fn (MemoryEntry $entry) => $this->entryLine($entry))->implode("\n"));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Il testo da cercare. Vuoto: tutte le voci.'),
            'scope' => $schema->string()->description('Solo le voci di questo ambito (per esempio «backend»).'),
            'type' => $schema->string()->enum(MemoryEntry::TYPES)->description('Solo le voci di questo tipo.'),
            'archived' => $schema->boolean()->description('true: cerca fra le voci archiviate invece che fra quelle attive.'),
        ];
    }
}
