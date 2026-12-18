<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MemoryEntry;
use App\Models\MemoryEntryVersion;
use App\Models\TaskEvent;
use App\Support\Present;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What happened in Mizarel, most recent first: entries and documents created,
 * changed, extended, archived, restored, what happened to the tasks, and by whom.
 *
 * It is rebuilt from what is already stored: every change leaves the version
 * before in the history with who replaced it and how, and a creation is the
 * first version (in the history if the item changed since, otherwise the item
 * itself). No table of its own to keep in sync.
 */
class Activity
{
    /**
     * @return Collection<int, array{at: Carbon, who: string, agent: bool, event: string, kind: string, address: string, title: string, url: string, archived: bool}>
     */
    public function recent(int $limit = 30, ?Carbon $since = null): Collection
    {
        $entries = MemoryEntry::query()->with('scope')->get()->keyBy('id');
        // The documents mirrored from the repositories change by themselves every night: they are not activity of the team.
        $documents = Document::query()->with('scope')->whereNull('repo')->get()->keyBy('id');
        $events = collect();

        // Changes: each previous version says when and by whom it was replaced.
        $entryVersions = MemoryEntryVersion::query()
            ->when($since, fn ($q) => $q->where('replaced_at', '>=', $since))
            ->orderByDesc('replaced_at')->limit($limit * 3)->get();

        foreach ($entryVersions as $version) {
            $entry = $entries[$version->memory_entry_id] ?? null;
            $entry && $events->push($this->entryEvent($entry, $version->replaced_at, $version->replaced_by, $version->event));
        }

        $documentVersions = DocumentVersion::query()
            ->whereIn('document_id', $documents->keys())
            ->when($since, fn ($q) => $q->where('replaced_at', '>=', $since))
            ->orderByDesc('replaced_at')->limit($limit * 3)->get();

        foreach ($documentVersions as $version) {
            $document = $documents[$version->document_id] ?? null;
            $document && $events->push($this->documentEvent($document, $version->replaced_at, $version->replaced_by, $version->event));
        }

        // The tasks keep their own story: notes, moves, who took them.
        TaskEvent::query()->with('task.project')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->orderByDesc('id')->limit($limit)->get()
            ->each(fn (TaskEvent $event) => $events->push($this->taskEvent($event)));

        // Creations: the first version, wherever it is now.
        $firstEntryVersions = MemoryEntryVersion::query()->where('version', 1)->get()->keyBy('memory_entry_id');
        foreach ($entries as $entry) {
            $first = $firstEntryVersions[$entry->id] ?? null;
            $events->push($this->entryEvent($entry, $entry->created_at, $first?->author ?? $entry->author, 'create'));
        }

        $firstDocumentVersions = DocumentVersion::query()->where('version', 1)->get()->keyBy('document_id');
        foreach ($documents as $document) {
            $first = $firstDocumentVersions[$document->id] ?? null;
            $events->push($this->documentEvent($document, $document->created_at, $first?->author ?? $document->author, 'create'));
        }

        return $events
            ->filter(fn ($event) => $event['at'] !== null && ($since === null || $event['at']->gte($since)))
            ->sortByDesc(fn ($event) => $event['at']->getTimestamp())
            ->take($limit)
            ->values();
    }

    /** How many changes in the last days, and by how many people. */
    public function summary(int $days = 7): array
    {
        $events = $this->recent(1000, now()->subDays($days));

        return [
            'changes' => $events->count(),
            'people' => $events->pluck('who')->map(fn ($who) => self::person($who))->unique()->count(),
            'by_agents' => $events->where('agent', true)->count(),
        ];
    }

    /** «agent (Mario Rossi)» → «Mario Rossi»: the person behind a signature. */
    public static function person(string $who): string
    {
        return preg_match('/\(([^)]+)\)\s*$/', $who, $m) ? $m[1] : $who;
    }

    private function entryEvent(MemoryEntry $entry, ?Carbon $at, string $who, string $event): array
    {
        return [
            'at' => $at,
            'who' => $who,
            'agent' => str_starts_with($who, 'agent'),
            'event' => $event,
            'kind' => 'entry',
            'address' => $entry->address(),
            'title' => $entry->description,
            'url' => route('memory.show', [$entry->scope->key, $entry->name]),
            'archived' => $entry->archived_at !== null,
        ];
    }

    private function taskEvent(TaskEvent $event): array
    {
        return [
            'at' => $event->created_at,
            'who' => $event->author,
            'agent' => str_starts_with($event->author, 'agent'),
            'event' => $event->event,
            'kind' => 'task',
            'change' => Present::taskChange($event),
            'address' => $event->task->address(),
            'title' => $event->task->title,
            'url' => route('tasks.show', $event->task->address()),
            'archived' => $event->task->archived_at !== null,
        ];
    }

    private function documentEvent(Document $document, ?Carbon $at, string $who, string $event): array
    {
        return [
            'at' => $at,
            'who' => $who,
            'agent' => str_starts_with($who, 'agent'),
            'event' => $event,
            'kind' => 'document',
            'address' => $document->address(),
            'title' => $document->title,
            'url' => route('documents.show', [$document->scope->key, $document->slug]),
            'archived' => $document->archived_at !== null,
        ];
    }
}
