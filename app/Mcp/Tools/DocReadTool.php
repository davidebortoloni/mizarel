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
#[Description('Reads a Mizarel document (scope/name), with its version. For uploaded files it returns the extracted text and the link to download the original. Long documents come in parts of 12,000 characters: to avoid reading them all, search first with doc_search, which says which part the passage is in, and ask only for that one with part.')]
#[IsReadOnly]
class DocReadTool extends MizarelTool
{
    /** Characters per part (about 3,000 tokens): a long PDF must not fill the agent's context, and doc_search finds the right passage first. */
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
                return Response::error("the document has {$parts} parts");
            }

            $header = [
                $document->address().' · '.($document->kind === 'file' ? "file {$document->file_name}" : 'text')." · version {$document->version}"
                    .($document->archived_at ? ' · ARCHIVED' : ''),
                $document->title,
                $document->description,
                'changed on '.$document->updated_at?->timezone(config('mizarel.timezone'))->format('Y-m-d H:i')." by {$document->author}".($document->note ? " ({$document->note})" : ''),
                'page: '.$this->pageUrl('documents.show', [$document->scope->key, $document->slug]),
            ];

            // A document of a repository opens with what it is worth: a proposal must not be taken for what the code does.
            if ($document->fromRepository()) {
                array_unshift($header, '⚠ '.RepositoryDocs::notice($document));
                $header[] = 'in the repository: '.$document->repoUrl();
            }

            if ($document->kind === 'file') {
                $header[] = 'original: '.$this->pageUrl('documents.download', [$document->scope->key, $document->slug]);

                if ($length === 0) {
                    return Response::text(implode("\n", $header)."\n\n(No text could be extracted from this file: download it from the page.)");
                }
            }

            if ($parts > 1) {
                $header[] = "part {$part} of {$parts}";
            }

            return Response::text(implode("\n", $header)."\n\n".mb_substr($document->body, ($part - 1) * self::PART_SIZE, self::PART_SIZE));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('The address of the document, scope/name.')->required(),
            'part' => $schema->integer()->description('For long documents: which part (from 1).'),
        ];
    }
}
