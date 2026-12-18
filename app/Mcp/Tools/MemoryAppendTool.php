<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('memory_append')]
#[Description('Adds a paragraph at the end of an existing Mizarel entry, without rewriting it and without needing the version. Handy for updating the state of a piece of work («2026-12-16: ...»).')]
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

            return Response::text("Appended to {$entry->address()}, now at version {$entry->version}.");
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('The address of the entry, scope/name.')->required(),
            'body' => $schema->string()->description("The paragraph to add, in Markdown, with the date. {$this->language()}")->required(),
        ];
    }
}
