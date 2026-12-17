<?php

namespace App\Mcp\Tools;

use App\Services\Documents\DocumentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('doc_write')]
#[Description('Crea un documento di testo (Markdown) in Mizarel o ne scrive una nuova versione intera (in quel caso serve la versione letta con doc_read). Per testi lunghi: analisi, specifiche, procedure, passaggi di consegne. Mai password o chiavi. I file (PDF, Word) si caricano dalla pagina web.')]
class DocWriteTool extends MizarelTool
{
    protected const WRITES = true;

    public function handle(Request $request, DocumentStore $documents): Response
    {
        $data = $request->all();

        return $this->safely(function () use ($request, $data, $documents) {
            $result = $documents->saveText(
                array_intersect_key($data, array_flip(['address', 'title', 'description', 'body', 'note', 'version'])),
                $this->author($request->user()),
                $request->user(),
            );

            $document = $result['document'];
            $what = $result['created'] ? 'Creato' : ($result['changed'] ? 'Aggiornato' : 'Nessuna modifica (il testo era identico)');

            return Response::text("{$what}: {$document->address()}, versione {$document->version}. Pagina: "
                .$this->pageUrl('documents.show', [$document->scope->key, $document->slug]));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('Ambito/nome del documento, il nome in minuscole, cifre e trattini (es. «backend/analisi-lock-contenuti»).')->required(),
            'title' => $schema->string()->description('Il titolo, leggibile.')->required(),
            'description' => $schema->string()->description('Una riga che dice di cosa parla.')->required(),
            'body' => $schema->string()->description('Il testo intero, in Markdown.')->required(),
            'note' => $schema->string()->description('Cosa cambia in questa versione, in una riga.'),
            'version' => $schema->integer()->description('Solo per un documento che esiste: la versione letta con doc_read.'),
        ];
    }
}
