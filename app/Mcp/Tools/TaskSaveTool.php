<?php

namespace App\Mcp\Tools;

use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Name('task_save')]
#[Description('Creates a task (with `project` and `title`), or changes the one given in `task`: send only what changes. Moves it on the board, assigns it, changes its priority, archives it. To start working on a task use task_take; to add what you found or did use task_note.')]
class TaskSaveTool extends TaskTool
{
    protected const WRITES = true;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'task' => ['nullable', 'string', 'max:30'],
            'project' => ['nullable', 'string', 'max:20'],
            'title' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'max:20'],
            'assignee' => ['nullable', 'string', 'max:190'],
            'before' => ['nullable', 'string', 'max:30'],
            'version' => ['nullable', 'integer'],
            'archived' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $me = $request->user();
            $author = $this->author($me);
            $data = array_filter(array_intersect_key($validated, array_flip(['title', 'description', 'status', 'version'])), fn ($value) => $value !== null);

            if (isset($validated['assignee'])) {
                $data['assignee'] = $this->person($validated['assignee'], $me);
            }

            if (empty($validated['task'])) {
                if (empty($validated['project'])) {
                    throw new HttpException(422, 'say which one: `task` to change a task, `project` to create one');
                }

                $task = $this->tasks->create($validated['project'], $data, $author, $me);

                if (! empty($validated['before'])) {
                    $task = $this->tasks->update($task->address(), ['before' => $this->before($validated['before'])], $author, $me)['task'];
                }

                return Response::text("Created: {$this->state($task)} ".$this->pageUrl('tasks.show', [$task->address()]));
            }

            if (! empty($validated['before'])) {
                $data['before'] = $this->before($validated['before']);
            }

            return Response::text(DB::transaction(function () use ($validated, $data, $author, $me) {
                $archived = $validated['archived'] ?? null;
                $changed = $archived === false && $this->tasks->setArchived($validated['task'], false, $author, $me)['changed'];
                $changed = ($data !== [] && $this->tasks->update($validated['task'], $data, $author, $me)['changed']) || $changed;
                $changed = ($archived === true && $this->tasks->setArchived($validated['task'], true, $author, $me)['changed']) || $changed;

                return ($changed ? 'Updated: ' : 'No changes: ').$this->state($this->tasks->find($validated['task']));
            }));
        });
    }

    private function before(string $value): ?string
    {
        return strtolower(trim($value)) === 'end' ? null : $value;
    }

    private function state(Task $task): string
    {
        return "{$task->address()} «{$task->title}», {$task->status}, assigned to ".($task->assignee?->name ?? 'nobody').", version {$task->version}".($task->archived_at ? ', archived' : '').'.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task to change (for example WEB-12). Left out: a new one is created.'),
            'project' => $schema->string()->description('Only for a new task: the key of its project.'),
            'title' => $schema->string()->description("One line saying what has to be done. {$this->language()}"),
            'description' => $schema->string()->description('In Markdown, same language as the title, for a colleague who knows nothing of this conversation: why, what is expected, how to know it is finished. Mention the entries of the memory it needs by address (scope/name).'),
            'status' => $schema->string()->enum(Task::STATUSES)->description('The column: backlog (default for a new task), todo (ready to be taken), doing, review (someone has to check it), done.'),
            'assignee' => $schema->string()->description(self::ASSIGNEE_HELP),
            'before' => $schema->string()->description('Priority: the task of the same column to put it in front of, or «end» for the bottom.'),
            'version' => $schema->integer()->description('Needed to change title or description: the version read with task_read.'),
            'archived' => $schema->boolean()->description('true to archive the task, false to restore it.'),
        ];
    }
}
