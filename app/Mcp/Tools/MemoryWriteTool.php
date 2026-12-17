<?php

namespace App\Mcp\Tools;

use App\Models\MemoryEntry;
use App\Services\Memory\Review;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('memory_write')]
#[Description('Crea una voce in Mizarel, oppure sostituisce per intero una voce che esiste (in quel caso serve la versione letta con memory_read, così non si cancella il lavoro di un collega). Testo in Markdown. Per aggiungere qualcosa a una voce esistente senza riscriverla usa memory_append.')]
class MemoryWriteTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $data = $request->all();

        return $this->safely(function () use ($request, $data) {
            $result = $this->store->save(
                array_intersect_key($data, array_flip(['address', 'type', 'description', 'body', 'always', 'version', 'move_to'])),
                $this->author($request->user()),
                $request->user(),
            );

            $entry = $result['entry'];
            $what = $result['created'] ? 'Creata' : ($result['changed'] ? 'Aggiornata' : 'Nessuna modifica (il testo era identico)');
            $text = "{$what}: {$entry->address()}, versione {$entry->version}.";

            // A new entry that looks like existing ones: say so, so the agent can combine them now.
            if ($result['created']) {
                $similar = app(Review::class)->similarTo($entry->name, $entry->description, $entry->id, scopeId: $entry->scope_id)->take(3);

                if ($similar->isNotEmpty()) {
                    $text .= "\n\nAttenzione, ci sono voci che sembrano parlare della stessa cosa:\n"
                        .$similar->map(fn ($row) => "- {$row['entry']->address()}: {$row['entry']->description}")->implode("\n")
                        ."\nLeggile: se è un doppione, porta il contenuto nella voce esistente (memory_write con la sua versione o memory_append) e archivia questa (memory_archive).";
                }
            }

            return Response::text($text);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('Ambito/nome della voce: il nome in minuscole, cifre e trattini, che dica di cosa parla (es. «media/diagnosi-video-vuoti»). Ambito «comune» se vale per tutti i progetti.')->required(),
            'type' => $schema->string()->enum(MemoryEntry::TYPES)->description('rule: come si lavora, correzioni con il perché; project: decisioni e stato; reference: dove trovare cose fuori; technical: istruzioni tecniche; user: chi sono le persone.')->required(),
            'description' => $schema->string()->description('Una riga che dice di cosa parla la voce: finisce nell\'indice.')->required(),
            'body' => $schema->string()->description('Il testo intero della voce, in Markdown.')->required(),
            'version' => $schema->integer()->description('Solo per sostituire una voce che esiste: la versione letta con memory_read.'),
            'always' => $schema->boolean()->description('true solo per le poche regole che ogni conversazione deve avere davanti dall\'inizio.'),
            'move_to' => $schema->string()->description('Solo per spostare o rinominare una voce che esiste: il nuovo indirizzo ambito/nome.'),
        ];
    }
}
