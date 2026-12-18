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
#[Description('Creates an entry in Mizarel, or replaces an existing entry in full (in that case it needs the version read with memory_read, so a colleague\'s work is not wiped out). Text in Markdown. To add something to an existing entry without rewriting it, use memory_append.')]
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
            $what = $result['created'] ? 'Created' : ($result['changed'] ? 'Updated' : 'No changes (the text was identical)');
            $text = "{$what}: {$entry->address()}, version {$entry->version}.";

            // A new entry that looks like existing ones: say so, so the agent can combine them now.
            if ($result['created']) {
                $similar = app(Review::class)->similarTo($entry->name, $entry->description, $entry->id, scopeId: $entry->scope_id)->take(3);

                if ($similar->isNotEmpty()) {
                    $text .= "\n\nCareful, there are entries that seem to be about the same thing:\n"
                        .$similar->map(fn ($row) => "- {$row['entry']->address()}: {$row['entry']->description}")->implode("\n")
                        ."\nRead them: if this is a duplicate, move the content into the existing entry (memory_write with its version, or memory_append) and archive this one (memory_archive).";
                }
            }

            return Response::text($text);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('Scope/name of the entry: the name in lowercase letters, digits and hyphens, saying what it is about (e.g. «media/empty-video-diagnosis»). Scope «general» if it applies to all projects.')->required(),
            'type' => $schema->string()->enum(MemoryEntry::TYPES)->description('rule: how we work, corrections with the reason why; project: decisions and state; reference: where to find things outside; technical: technical instructions; user: who the people are.')->required(),
            'description' => $schema->string()->description('One line saying what the entry is about: it goes into the index.')->required(),
            'body' => $schema->string()->description("The whole text of the entry, in Markdown. {$this->language()}")->required(),
            'version' => $schema->integer()->description('Only to replace an existing entry: the version read with memory_read.'),
            'always' => $schema->boolean()->description('true only for the few rules every conversation must have in front of it from the start.'),
            'move_to' => $schema->string()->description('Only to move or rename an existing entry: the new scope/name address.'),
        ];
    }
}
