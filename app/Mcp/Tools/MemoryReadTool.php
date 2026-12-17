<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('memory_read')]
#[Description('Legge una voce intera di Mizarel, con la sua versione (serve per modificarla). L\'indirizzo è ambito/nome, per esempio «comune/stile-codice». Con history=true mostra anche le versioni precedenti.')]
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

            $older = $versions->map(fn ($version) => "--- versione {$version->version}, scritta da {$version->author}, sostituita il "
                .$version->replaced_at?->timezone('Europe/Rome')->format('d/m/Y H:i')." da {$version->replaced_by} ({$version->event})\n{$version->body}");

            return Response::text($this->renderEntry($entry)."\n\n=== Versioni precedenti ===\n".($older->isEmpty() ? 'nessuna' : $older->implode("\n\n")));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('L\'indirizzo della voce, ambito/nome: per esempio «backend/commit-con-id-ticket».')->required(),
            'history' => $schema->boolean()->description('true: anche le versioni precedenti.'),
        ];
    }
}
