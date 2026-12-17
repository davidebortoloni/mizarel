<?php

namespace App\Mcp\Tools;

use App\Services\Documents\DocumentStore;
use App\Services\Documents\RepositoryDocs;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('doc_read')]
#[Description('Legge un documento di Mizarel (ambito/nome), con la sua versione. Per i file caricati restituisce il testo estratto e il link per scaricare l\'originale. I documenti lunghi arrivano a pezzi da 12.000 caratteri: per non leggerli tutti, cerca prima con doc_search, che dice in quale parte sta il passaggio, e chiedi solo quella con part.')]
#[IsReadOnly]
class DocReadTool extends MizarelTool
{
    /** Characters per part (about 3.000 tokens): a long PDF must not fill the agent's context, and doc_search finds the right passage first. */
    public const PART_SIZE = 12_000;

    public function handle(Request $request, DocumentStore $documents): Response
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:130'],
            'part' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->safely(function () use ($validated, $documents) {
            $document = $documents->find($validated['address']);
            $part = (int) ($validated['part'] ?? 1);
            $length = mb_strlen($document->body);
            $parts = max(1, (int) ceil($length / self::PART_SIZE));

            if ($part > $parts) {
                return Response::error("il documento ha {$parts} parti");
            }

            $header = [
                $document->address().' · '.($document->kind === 'file' ? "file {$document->file_name}" : 'testo')." · versione {$document->version}"
                    .($document->archived_at ? ' · ARCHIVIATO' : ''),
                $document->title,
                $document->description,
                'modificato il '.$document->updated_at?->timezone('Europe/Rome')->format('d/m/Y H:i')." da {$document->author}".($document->note ? " ({$document->note})" : ''),
                'pagina: '.$this->pageUrl('documents.show', [$document->scope->key, $document->slug]),
            ];

            // A document of a repository opens with what it is worth: a proposal must not be taken for what the code does.
            if ($document->fromRepository()) {
                array_unshift($header, '⚠ '.RepositoryDocs::notice($document));
                $header[] = 'nel repository: '.$document->repoUrl();
            }

            if ($document->kind === 'file') {
                $header[] = 'originale: '.$this->pageUrl('documents.download', [$document->scope->key, $document->slug]);

                if ($length === 0) {
                    return Response::text(implode("\n", $header)."\n\n(Da questo file non è stato possibile estrarre il testo: si scarica dalla pagina.)");
                }
            }

            if ($parts > 1) {
                $header[] = "parte {$part} di {$parts}";
            }

            return Response::text(implode("\n", $header)."\n\n".mb_substr($document->body, ($part - 1) * self::PART_SIZE, self::PART_SIZE));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('L\'indirizzo del documento, ambito/nome.')->required(),
            'part' => $schema->integer()->description('Per i documenti lunghi: quale parte (dalla 1).'),
        ];
    }
}
