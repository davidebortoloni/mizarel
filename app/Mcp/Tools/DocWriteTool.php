<?php

namespace App\Mcp\Tools;

use App\Services\Documents\DocumentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('doc_write')]
#[Description('Creates a text document (Markdown) in Mizarel or writes a whole new version of it (in that case it needs the version read with doc_read). For long texts: analyses, specifications, procedures, handovers. Never passwords or keys. Files (PDF, Word) are uploaded from the web page.')]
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
            $what = $result['created'] ? 'Created' : ($result['changed'] ? 'Updated' : 'No changes (the text was identical)');

            return Response::text("{$what}: {$document->address()}, version {$document->version}. Page: "
                .$this->pageUrl('documents.show', [$document->scope->key, $document->slug]));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('Scope/name of the document, the name in lowercase letters, digits and hyphens (e.g. «backend/content-lock-analysis»).')->required(),
            'title' => $schema->string()->description('The title, human-readable.')->required(),
            'description' => $schema->string()->description('One line saying what it is about.')->required(),
            'body' => $schema->string()->description("The whole text, in Markdown. {$this->language()}")->required(),
            'note' => $schema->string()->description('What changes in this version, in one line.'),
            'version' => $schema->integer()->description('Only for an existing document: the version read with doc_read.'),
        ];
    }
}
