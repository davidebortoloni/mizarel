<?php

namespace App\Services\Memory;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Project;
use App\Models\Scope;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use App\Support\Locales;
use Illuminate\Support\Collection;

/**
 * The text an agent receives when it starts working: how Mizarel works, the
 * scopes, the entries marked `always` in full, then the index of the entries
 * and of the documents (address and one line).
 *
 * It is kept lean on purpose: an agent sends it again with every step of a
 * conversation, and most of the team pays for those tokens (Cursor at $20 a
 * month). So, with a scope, the index has the entries and documents of that
 * scope, of its parent or its sub-scopes, and of `general`; the other scopes
 * are only counted, and are one
 * `memory_search` away. Without a scope everything is listed while it fits,
 * then the other scopes fall back to the counts too.
 *
 * An agent that does not know an entry exists will never read it, so what is
 * left out is always named (how many, and how to find them).
 *
 * The text is in English, whatever the team speaks: every agent reads it. It
 * says which language the memory is written in (one for the whole team, chosen
 * by an admin) and which language the person the agent works for speaks.
 */
class MemoryContext
{
    /** About 2.500–3.000 tokens at most. */
    public const DEFAULT_BUDGET = 10_000;

    /** The projects and the open tasks listed at the start; the others are one `task_list` away. */
    private const MAX_PROJECTS = 12;

    private const MAX_TASKS = 8;

    public function __construct(private readonly TaskStore $tasks, private readonly ProjectStore $projects) {}

    public function build(int $budget = self::DEFAULT_BUDGET, ?string $scopeKey = null, ?User $user = null): string
    {
        $budget = max(2_000, min($budget, 200_000));
        $scopes = Scope::tree();
        $focus = $scopeKey !== null ? $scopes->firstWhere('key', strtolower(trim($scopeKey))) : null;
        $shared = $scopes->firstWhere('key', Scope::SHARED);

        // Near the focus: the scope itself, its parent (what is true for all its siblings), its sub-scopes, and `general`.
        $nearIds = $focus === null ? [] : array_values(array_filter([
            $focus->id,
            $focus->parent_id,
            ...$scopes->where('parent_id', $focus->id)->pluck('id')->all(),
        ]));
        $near = fn ($item) => in_array($item->scope_id, $nearIds, true) || $item->scope_id === $shared?->id;
        $order = $scopes->pluck('id')->flip();

        $entries = MemoryEntry::query()
            ->active()
            ->get(['id', 'scope_id', 'name', 'type', 'description', 'always', 'position'])
            ->sortBy(fn (MemoryEntry $entry) => [
                $focus !== null && $entry->scope_id === $focus->id ? 0 : 1,
                $order[$entry->scope_id] ?? 999,
                $entry->position,
                $entry->name,
            ])
            ->values();

        // The documents mirrored from the repositories are many and change by themselves: they are only counted.
        [$mirrored, $documents] = Document::query()->active()->orderByDesc('updated_at')->get(['scope_id', 'slug', 'title', 'repo'])
            ->partition(fn (Document $document) => $document->repo !== null);

        $keyOf = $scopes->pluck('key', 'id');
        $address = fn ($item, string $field = 'name') => ($keyOf[$item->scope_id] ?? '?').'/'.$item->{$field};

        $header = $this->header($scopes, $focus, $user);
        $work = $this->work($user);
        $used = mb_strlen($header) + mb_strlen((string) $work) + 200;

        // The `always` entries of this scope and of `general` in full (all of them without a scope), while they fit.
        $always = $entries->where('always', true)->filter(fn (MemoryEntry $entry) => $focus === null || $near($entry));
        $bodies = MemoryEntry::query()->whereIn('id', $always->pluck('id'))->pluck('body', 'id');
        $full = [];
        $postponed = collect();

        foreach ($always as $entry) {
            $block = '### '.$address($entry)." · {$entry->type}\n".$bodies[$entry->id];

            if ($used + mb_strlen($block) + 2 <= $budget * 0.6) {
                $full[] = $block;
                $used += mb_strlen($block) + 2;
            } else {
                $postponed->push($entry);
            }
        }

        $indexed = $entries->reject(fn (MemoryEntry $entry) => $always->contains('id', $entry->id) && ! $postponed->contains('id', $entry->id));
        $entryLine = fn (MemoryEntry $entry) => '- '.($postponed->contains('id', $entry->id) ? '★ ' : '').$address($entry).": {$entry->description}";
        $documentLine = fn (Document $document) => '- '.$address($document, 'slug').": {$document->title}";

        // Near: listed whatever happens. Far: listed only if everything fits, else counted per scope.
        [$nearEntries, $farEntries] = $focus === null
            ? $indexed->partition(fn ($entry) => $entry->scope_id === $shared?->id || $postponed->contains('id', $entry->id))
            : $indexed->partition(fn ($entry) => $near($entry) || $postponed->contains('id', $entry->id));
        [$nearDocuments, $farDocuments] = $documents->partition($near);

        // The `always` entries that did not fit in full open the index, so they never lose their description.
        $nearEntries = $nearEntries->sortBy(fn ($entry) => $postponed->contains('id', $entry->id) ? 0 : 1)->values();

        $lines = fn (Collection $items, callable $line) => $items->map($line)->values()->all();
        $size = fn (array $lines) => array_sum(array_map(fn ($line) => mb_strlen($line) + 1, $lines));

        $entryIndex = $lines($nearEntries, $entryLine);
        $documentIndex = $lines($nearDocuments, $documentLine);
        $farEntryLines = $lines($farEntries, $entryLine);
        $farDocumentLines = $lines($farDocuments, $documentLine);
        $counted = null;

        if ($focus === null && $used + $size($entryIndex) + $size($documentIndex) + $size($farEntryLines) + $size($farDocumentLines) <= $budget) {
            $entryIndex = [...$entryIndex, ...$farEntryLines];
            $documentIndex = [...$documentIndex, ...$farDocumentLines];
        } else {
            $counted = $this->counts($scopes, $farEntries, $farDocuments, $focus);
            $used += mb_strlen((string) $counted);

            // A scope with many entries: they still fit the budget, the last ones by name only.
            $documentRoom = min($size($documentIndex), 1_500);
            $entryIndex = $this->fit(
                array_map(fn ($line) => ['line' => $line, 'name' => explode(':', substr($line, 2))[0]], $entryIndex),
                $budget - $used - $documentRoom,
            );
            $used += $size($entryIndex);
            $documentIndex = $this->fit(
                array_map(fn ($line) => ['line' => $line, 'name' => explode(':', substr($line, 2))[0]], $documentIndex),
                $budget - $used,
            );
        }

        $parts = array_filter([$header, $work]);

        if ($full !== []) {
            $parts[] = "## Always know\n".implode("\n\n", $full);
        }

        if ($entryIndex !== []) {
            $parts[] = "## Index of the entries\nRead them with `memory_read` when the work needs them".($postponed->isNotEmpty() ? ' (★ = read now, they did not fit above)' : '').".\n".implode("\n", $entryIndex);
        } elseif ($entries->isEmpty()) {
            $parts[] = '(No entries yet.)';
        }

        if ($documentIndex !== []) {
            $parts[] = "## Documents\nRead them with `doc_read`, search them with `doc_search`.\n".implode("\n", $documentIndex);
        }

        if ($counted !== null) {
            $parts[] = $counted;
        }

        if ($mirrored->isNotEmpty()) {
            $perScope = $mirrored->groupBy('scope_id')->map->count()->sortDesc()
                ->map(fn (int $n, $scopeId) => '`'.($keyOf[$scopeId] ?? '?')."` {$n}")->implode(', ');
            $parts[] = "## Documents from the repositories\n{$mirrored->count()} documents taken every night from the team's repositories ({$perScope}): search them with `doc_search` and read them with `doc_read`, which says where they come from and what they are (analysis or proposal, guide, report). They are changed in the repository, not here.";
        }

        return implode("\n\n", $parts);
    }

    /**
     * Lines with the description while they fit; when they don't all fit, they
     * use at most 60% of the room so the remaining ones can at least be named.
     */
    private function fit(array $rows, int $room): array
    {
        $room = max(0, $room);
        $all = array_sum(array_map(fn ($row) => mb_strlen($row['line']) + 1, $rows));
        $ceiling = $all <= $room ? $room : (int) ($room * 0.6);
        $out = [];
        $size = 0;
        $i = 0;

        for (; $i < count($rows); $i++) {
            if ($size + mb_strlen($rows[$i]['line']) + 1 > $ceiling) {
                break;
            }
            $out[] = $rows[$i]['line'];
            $size += mb_strlen($rows[$i]['line']) + 1;
        }

        if ($i < count($rows)) {
            $names = [];
            $j = $i;

            for (; $j < count($rows); $j++) {
                if ($size + mb_strlen($rows[$j]['name']) + 2 > $room - 120) {
                    break;
                }
                $names[] = $rows[$j]['name'];
                $size += mb_strlen($rows[$j]['name']) + 2;
            }

            if ($names !== []) {
                $out[] = '- more: '.implode(', ', $names);
            }

            if ($j < count($rows)) {
                $out[] = '- …and '.(count($rows) - $j).' more: find them with the search';
            }
        }

        return $out;
    }

    /** The scopes left out of the index, counted: the agent knows they exist and how to reach them. */
    private function counts(Collection $scopes, Collection $entries, Collection $documents, ?Scope $focus): ?string
    {
        $rows = [];

        foreach ($scopes as $scope) {
            $e = $entries->where('scope_id', $scope->id)->count();
            $d = $documents->where('scope_id', $scope->id)->count();

            if ($e + $d > 0) {
                $rows[] = "`{$scope->key}` ".implode(' and ', array_filter([
                    $e ? $e.($e === 1 ? ' entry' : ' entries') : null,
                    $d ? $d.($d === 1 ? ' document' : ' documents') : null,
                ]));
            }
        }

        if ($rows === []) {
            return null;
        }

        $why = $focus !== null ? 'Outside this scope' : 'In the other scopes';

        return "## Other scopes\n{$why}: ".implode(', ', $rows).'. Not listed, to save room: find them with `memory_search` and `doc_search` (also without a scope), or with `memory_context` and the scope.';
    }

    /**
     * The projects (key and name) and the tasks this person has open: a few lines,
     * because they stay in the conversation. Nothing at all while there are no projects.
     */
    private function work(?User $user): ?string
    {
        $projects = $this->projects->list();

        if ($projects->isEmpty()) {
            return null;
        }

        $shown = $projects->take(self::MAX_PROJECTS)->map(fn (Project $project) => "{$project->key} «{$project->name}»")->implode(', ');
        $more = $projects->count() - self::MAX_PROJECTS;
        $lines = [
            '## Projects and tasks',
            "Projects: {$shown}".($more > 0 ? " and {$more} more" : '').'. Tasks are `KEY-number` (`task_list`, `task_read`)'.($user === null || $user->canWrite() ? ': when your person asks you to work on one, or on the next one, start with `task_take`.' : '.'),
        ];

        $mine = $user === null ? collect() : $this->tasks->list(['assignee' => $user, 'status' => ['doing', 'review', 'todo']])
            ->sortBy(fn (Task $task) => array_search($task->status, ['doing', 'review', 'todo'], true))->values();

        if ($mine->isNotEmpty()) {
            $lines[] = "Open tasks of {$user->name}:";
            array_push($lines, ...$mine->take(self::MAX_TASKS)->map(fn (Task $task) => "- {$task->address()} ({$task->status}): {$task->title}"));

            if ($mine->count() > self::MAX_TASKS) {
                $lines[] = '- …and '.($mine->count() - self::MAX_TASKS).' more: `task_list` with assignee «me»';
            }
        }

        return implode("\n", $lines);
    }

    private function header(Collection $scopes, ?Scope $focus, ?User $user): string
    {
        $memory = Locales::ENGLISH_NAMES[Locales::memory()];

        $lines = [
            '# Mizarel, the shared memory of the team',
            'The shared memory of the development team: ways of working, decisions, state of the work, references, technical instructions for the projects, documents. Everyone\'s agents read it and write it.',
        ];

        if ($user !== null) {
            $lines[] = "You are working for {$user->name}".($user->canWrite() ? '.' : ', who has **read-only** access: you can read and search, not write.');
        }

        $lines = [...$lines,
            '',
            '## Languages',
            "- **The memory is written in {$memory}.** Write every entry, document, project, task and note in {$memory}, whatever language you talk to your person in. Colleagues may have written some entries by hand in other languages: read them anyway.",
        ];

        if ($user?->locale !== null && Locales::supports($user->locale)) {
            $lines[] = '- Your person reads '.Locales::ENGLISH_NAMES[$user->locale].': when you report what the memory says, report it in '.Locales::ENGLISH_NAMES[$user->locale].'.';
        } else {
            $lines[] = '- When you report what the memory says, use the language your person talks to you in.';
        }

        $lines = [...$lines,
            '',
            '## How to use it',
            '- Entries are `scope/name`. Before working on something, search (`memory_search`) and read (`memory_read`) the entries that matter. Read only what you need: every text you read stays in the conversation.',
        ];

        if ($user === null || $user->canWrite()) {
            $lines[] = '- **Write on your own, without asking**, whatever the rest of the team needs too: decisions and corrections with the reason, state of the work, causes found, procedures, pitfalls. One entry per fact. Search first: if it exists, update it (`memory_write` with its version) or add at the end (`memory_append`); if not, create it in the right scope (`general` if it is true for everyone; a new scope is created with `scope_save`).';
            $lines[] = '- Write for your colleagues, in a neutral tone, with absolute dates (2026-12-16). An outdated entry is archived (`memory_archive`). Long texts go in documents (`doc_write`).';
        }

        $lines[] = '- For the state of things the entries count, which the team keeps up to date. Documents are working material: an analysis or a proposal says what was meant to be done, not what the code does.';
        $lines[] = '- **Never passwords, keys, tokens or personal data of customers**: write where to find them, not the value.';
        $lines[] = '- Types: `rule` (how we work), `project` (decisions and state), `reference` (where to find things), `technical` (technical instructions), `user` (the people).';
        $lines[] = '';
        $lines[] = '## Scopes';

        if ($scopes->whereNotNull('parent_id')->isNotEmpty()) {
            $lines[] = 'Sub-scopes sit under their parent, which holds what is true for all of them: searching the parent finds their entries too.';
        }

        foreach ($scopes as $scope) {
            $lines[] = ($scope->parent_id ? '  ' : '')."- `{$scope->key}`: {$scope->description}".($focus?->id === $scope->id ? ' **(the one of this conversation)**' : '');
        }

        return implode("\n", $lines);
    }
}
