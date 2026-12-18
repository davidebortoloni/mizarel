<?php

namespace App\Mcp\Tools;

use App\Models\MemoryEntry;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use Illuminate\Support\Collection;

/**
 * What the tools of projects and tasks share: how a task is written for an
 * agent, and how a person is understood («me», a name, an email, «none»).
 */
abstract class TaskTool extends MizarelTool
{
    /** The notes given with a task: the last ones, within this many characters. */
    private const NOTES_BUDGET = 12_000;

    protected const ASSIGNEE_HELP = '«me» for the person you work for, the name or email of a colleague, «none» for nobody.';

    public function __construct(
        MemoryStore $store,
        protected readonly ProjectStore $projects,
        protected readonly TaskStore $tasks,
    ) {
        parent::__construct($store);
    }

    protected function person(string $who, ?User $me): ?User
    {
        return match (mb_strtolower(trim($who))) {
            'none', '' => null,
            'me' => $me,
            default => $this->tasks->person($who),
        };
    }

    protected function projectLine(Project $project): string
    {
        return "{$project->key} «{$project->name}» (memory scope `{$project->scope->key}`): {$project->description}";
    }

    protected function taskLine(Task $task): string
    {
        return '- '.$task->address().' ['.($task->assignee?->name ?? 'nobody')."]: {$task->title}";
    }

    /** A task as the agent reads it: what is needed to work on it and to change it. */
    protected function renderTask(Task $task): string
    {
        $project = $task->project->loadMissing('scope');
        $notes = $task->events()->where('event', 'note')->get();

        $text = implode(' · ', array_filter([
            $task->address(),
            $task->status,
            'assigned to '.($task->assignee?->name ?? 'nobody'),
            "version {$task->version}",
            $task->archived_at ? 'ARCHIVED' : null,
        ]))."\n{$task->title}\n"
            ."project {$project->name}, memory scope `{$project->scope->key}`; created on {$this->when($task->created_at)} by {$task->author}\n\n"
            .($task->description !== '' ? $task->description : '(No description.)');

        if ($notes->isNotEmpty()) {
            $text .= "\n\n## Notes\n".$this->renderNotes($notes);
        }

        $cited = $this->citedEntries($task->title."\n".$task->description."\n".$notes->pluck('body')->implode("\n"));

        if ($cited->isNotEmpty()) {
            $text .= "\n\n## Entries of the memory it mentions\nRead the ones you need with `memory_read`.\n".$cited->map(fn (MemoryEntry $entry) => $this->entryLine($entry))->implode("\n");
        }

        return $text;
    }

    protected function when(mixed $date): string
    {
        return $date?->timezone(config('mizarel.timezone'))->format('Y-m-d H:i') ?? '?';
    }

    /** The last notes that fit, in order; the last one always. What is left out is counted. */
    private function renderNotes(Collection $notes): string
    {
        $blocks = [];
        $size = 0;

        foreach ($notes->reverse() as $note) {
            /** @var TaskEvent $note */
            $block = "### {$this->when($note->created_at)}, {$note->author}\n{$note->body}";
            $size += mb_strlen($block);

            if ($blocks !== [] && $size > self::NOTES_BUDGET) {
                break;
            }

            array_unshift($blocks, $block);
        }

        $left = $notes->count() - count($blocks);

        return ($left > 0 ? "({$left} older notes left out: `task_read` with history=true)\n\n" : '').implode("\n\n", $blocks);
    }

    /** @return Collection<int, MemoryEntry> the active entries whose address is in the text */
    private function citedEntries(string $text): Collection
    {
        preg_match_all('#(?<![\w/.-])([a-z0-9][a-z0-9-]{0,39})/([a-z0-9][a-z0-9-]{0,79})(?![\w/-])#', $text, $found, PREG_SET_ORDER);
        $addresses = collect($found)->map(fn ($m) => $m[0])->unique()->take(50);

        if ($addresses->isEmpty()) {
            return collect();
        }

        return MemoryEntry::query()->active()->with('scope')
            ->whereIn('name', $addresses->map(fn ($address) => explode('/', $address)[1])->unique())
            ->get()
            ->filter(fn (MemoryEntry $entry) => $addresses->contains($entry->address()))
            ->values();
    }
}
