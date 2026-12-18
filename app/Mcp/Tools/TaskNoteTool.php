<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('task_note')]
#[Description('Adds a note to a task, for whoever continues: what was done, what is left, where the code is, a question, a cause found. Notes cannot be changed. Never passwords, keys or tokens.')]
class TaskNoteTool extends TaskTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'task' => ['required', 'string', 'max:30'],
            'text' => ['required', 'string'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $note = $this->tasks->note($validated['task'], $validated['text'], $this->author($request->user()), $request->user());

            return Response::text("Note added to {$note->task->address()}.");
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task (for example WEB-12).')->required(),
            'text' => $schema->string()->description("The note, in Markdown, with absolute dates. {$this->language()}")->required(),
        ];
    }
}
