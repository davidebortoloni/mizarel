<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('task_take')]
#[Description('Takes a task for the person you work for: assigns it to them, moves it to doing and gives you all you need to start. Without `task` it takes the next one: the first in todo assigned to them, else the first that is free. Two agents never get the same one. Call it when your person asks you to work on a task, before starting.')]
class TaskTakeTool extends TaskTool
{
    protected const WRITES = true;

    private const NEXT_STEPS = "## While you work on it\n"
        ."- Before starting, read the entries of the memory it needs (`memory_search` in its scope).\n"
        ."- When you finish, or stop halfway, leave a `task_note` for whoever continues: what is done, what is left, where the code is (branch, commit, pull request).\n"
        ."- Then move it with `task_save`: `review` if someone has to check it, `done` only when your person says it is finished.\n"
        .'- What the rest of the team needs to know goes in the memory (`memory_write`, `memory_append`), not only in the note.';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'task' => ['nullable', 'string', 'max:30'],
            'project' => ['nullable', 'string', 'max:20'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $result = $this->tasks->take($request->user(), $this->author($request->user()), $validated['task'] ?? null ?: null, $validated['project'] ?? null ?: null);

            if ($result === null) {
                return Response::text('Nothing to take: in todo there is no task of this person and no free one. `task_list` shows the backlog and what the others are doing.');
            }

            return Response::text(($result['changed'] ? 'Taken.' : 'This person already had it.')."\n\n".$this->renderTask($result['task'])."\n\n".self::NEXT_STEPS);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task to take (for example WEB-12). Left out: the next one.'),
            'project' => $schema->string()->description('Only when taking the next one: look in this project (its key).'),
        ];
    }
}
