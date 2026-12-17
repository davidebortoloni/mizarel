<?php

namespace App\Mcp\Tools;

use App\Models\Document;
use App\Services\Documents\DocumentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('doc_search')]
#[Description('Cerca fra i documenti di Mizarel (analisi, specifiche, passaggi di consegne, PDF e Word caricati): titolo, descrizione e testo. Con un testo mostra anche il passaggio trovato e in quale parte del documento sta, da leggere con doc_read. Senza testo elenca tutti i documenti, anche solo di un ambito.')]
#[IsReadOnly]
class DocSearchTool extends MizarelTool
{
    public function handle(Request $request, DocumentStore $documents): Response
    {
        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:200'],
            'scope' => ['nullable', 'string', 'max:40'],
            'archived' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated, $documents) {
            $found = $documents->list([
                'q' => $validated['query'] ?? null,
                'scope' => $validated['scope'] ?? null,
                'archived' => $validated['archived'] ?? false,
            ]);

            if ($found->isEmpty()) {
                return Response::text('Nessun documento trovato.');
            }

            $query = trim((string) ($validated['query'] ?? ''));

            return Response::text($found->count()." documenti:\n".$found->map(fn (Document $document) => $this->documentLine($document).$this->passage($document, $query))->implode("\n"));
        });
    }

    /**
     * Where the text was found, and in which part: the agent reads that part
     * with doc_read instead of the whole document.
     */
    private function passage(Document $document, string $query): string
    {
        if ($query === '' || $document->body === '') {
            return '';
        }

        preg_match_all('/[\p{L}\p{N}]{3,}/u', $query, $words);
        $positions = array_filter(
            array_map(fn ($term) => mb_stripos($document->body, $term), [$query, ...$words[0]]),
            fn ($at) => $at !== false,
        );

        if ($positions === []) {
            return '';
        }

        $at = min($positions);
        $start = max(0, $at - 100);
        $piece = trim(preg_replace('/\s+/u', ' ', mb_substr($document->body, $start, 260)) ?? '');
        $parts = (int) ceil(mb_strlen($document->body) / DocReadTool::PART_SIZE);
        $where = $parts > 1 ? ' (parte '.(intdiv($at, DocReadTool::PART_SIZE) + 1)." di {$parts})" : '';

        return "\n  trovato{$where}: «".($start > 0 ? '…' : '').$piece.'…»';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Il testo da cercare. Vuoto: tutti i documenti.'),
            'scope' => $schema->string()->description('Solo i documenti di questo ambito.'),
            'archived' => $schema->boolean()->description('true: cerca fra i documenti archiviati.'),
        ];
    }
}
