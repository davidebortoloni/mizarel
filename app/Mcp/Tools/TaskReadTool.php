<?php

namespace App\Mcp\Tools;

use App\Models\TaskEvent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('task_read')]
#[Description('Reads a task: description, notes, version (needed to change title or description) and the entries of the memory it mentions. With history=true also every change made to it.')]
#[IsReadOnly]
class TaskReadTool extends TaskTool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'task' => ['required', 'string', 'max:30'],
            'history' => ['nullable', 'boolean'],
        ]);

        return $this->safely(function () use ($validated) {
            $task = $this->tasks->find($validated['task']);
            $text = $this->renderTask($task);

            if (! empty($validated['history'])) {
                $text .= "\n\n## History\n".$task->events->map($this->historyLine(...))->implode("\n");
            }

            return Response::text($text);
        });
    }

    private function historyLine(TaskEvent $event): string
    {
        $what = collect($event->changes ?? [])->map(fn ($change, $field) => match ($field) {
            'description' => "description, before it was:\n{$change[0]}",
            default => "{$field}: ".($change[0] ?? 'nobody').' → '.($change[1] ?? 'nobody'),
        })->implode('; ');

        return "- {$this->when($event->created_at)}, {$event->author}: {$event->event}".($what !== '' ? " ({$what})" : '').($event->body !== null ? "\n{$event->body}" : '');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task, project key and number (for example WEB-12).')->required(),
            'history' => $schema->boolean()->description('true to also get all the notes and changes, oldest first.'),
        ];
    }
}
