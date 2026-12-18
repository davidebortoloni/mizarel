<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('task_list')]
#[Description('Lists the projects and their tasks as on the board: by status, the most important first. Use it before creating a task, so you do not create duplicates. The finished tasks are only counted, unless you search or ask for status done.')]
#[IsReadOnly]
class TaskListTool extends TaskTool
{
    /** More than this would fill the conversation: the rest is counted. */
    private const MAX_PER_COLUMN = 30;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:'.implode(',', Task::STATUSES)],
            'assignee' => ['nullable', 'string', 'max:190'],
            'query' => ['nullable', 'string', 'max:200'],
            'archived' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($request, $validated) {
            $assignee = $validated['assignee'] ?? null;
            $filtered = $assignee !== null || ! empty($validated['query']) || ! empty($validated['status']) || ! empty($validated['archived']);

            $projects = ! empty($validated['project'])
                ? collect([$this->projects->find($validated['project'])])
                : $this->projects->list();

            if ($projects->isEmpty()) {
                return Response::text('No projects yet: create one with `project_save`.');
            }

            $tasks = $this->tasks->list([
                'project' => $validated['project'] ?? null,
                'status' => $validated['status'] ?? null,
                'assignee' => $assignee !== null ? ($this->person($assignee, $request->user()) ?? 'none') : null,
                'q' => $validated['query'] ?? null,
                'archived' => $validated['archived'] ?? false,
            ])->groupBy('project_id');

            // With a filter only the projects where something was found; without one all of them, also the empty ones.
            $blocks = $projects
                ->filter(fn (Project $project) => ! $filtered || $tasks->has($project->id))
                ->map(fn (Project $project) => $this->board($project, $tasks[$project->id] ?? collect(), ($validated['status'] ?? null) === 'done' || ! empty($validated['query'])));

            return Response::text($blocks->isEmpty() ? 'No tasks found.' : $blocks->implode("\n\n"));
        });
    }

    private function board(Project $project, Collection $tasks, bool $listDone): string
    {
        $lines = ['# '.$this->projectLine($project).($project->archived_at ? ' ARCHIVED' : '')];

        foreach (Task::STATUSES as $column) {
            $inColumn = $tasks->where('status', $column)->values();

            if ($inColumn->isEmpty()) {
                continue;
            }

            $lines[] = "## {$column} ({$inColumn->count()})";

            if ($column === 'done' && ! $listDone) {
                continue;
            }

            array_push($lines, ...$inColumn->take(self::MAX_PER_COLUMN)->map($this->taskLine(...)));

            if ($inColumn->count() > self::MAX_PER_COLUMN) {
                $lines[] = '- …and '.($inColumn->count() - self::MAX_PER_COLUMN).' more: narrow with query or assignee';
            }
        }

        return implode("\n", count($lines) === 1 ? [...$lines, '(No tasks.)'] : $lines);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Only this project, by key (for example WEB).'),
            'status' => $schema->string()->enum(Task::STATUSES)->description('Only the tasks in this column.'),
            'assignee' => $schema->string()->description('Only the tasks of this person: '.self::ASSIGNEE_HELP),
            'query' => $schema->string()->description('Only the tasks with these words in the title, description or notes.'),
            'archived' => $schema->boolean()->description('true: the archived tasks instead of the active ones.'),
        ];
    }
}
