<?php

namespace App\Services\Tasks;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Support\FullText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The tasks of the projects: the one place where they are read and written, by
 * the board and by the agents. A task is addressed as `KEY-number` (`WEB-12`).
 * The rules:
 *
 * - CHANGING TITLE OR DESCRIPTION NEEDS THE VERSION THAT WAS READ, like the
 *   entries of the memory: 409 if someone changed them in the meantime. Moving
 *   and assigning do not need it, because they cannot lose a text.
 * - A TASK IS TAKEN BY ONE PERSON. `take()` finds it, assigns it and moves it to
 *   «doing» in one transaction (SQLite takes the write lock at its start): two
 *   agents asking for the next task together get two different ones.
 * - THE ORDER IN A COLUMN IS THE PRIORITY. There is no other field for it.
 * - EVERYTHING STAYS in `task_events`: the notes, and each change with the value
 *   before. Tasks are archived, not deleted.
 *
 * Who may write is checked by the routes and by the MCP tools, as for the
 * memory; here it is checked that a task goes only to someone who can do it.
 */
class TaskStore
{
    public const MAX_TITLE = 200;

    public const MAX_DESCRIPTION = 50_000;

    public const MAX_NOTE = 20_000;

    private const ADDRESS_PATTERN = '/^([A-Z][A-Z0-9]{1,9})-([1-9][0-9]{0,8})$/';

    public function __construct(
        private readonly MemoryStore $memory,
        private readonly ProjectStore $projects,
    ) {}

    // ---------- reading ----------

    /**
     * The tasks of the active projects, in the order of the board.
     *
     * Filters: `project` (key, archived ones too), `status` (one or a list),
     * `assignee` (a User, or `none`), `q` (in title, description and notes),
     * `archived` (only the archived ones instead of the active ones).
     *
     * @return Collection<int, Task>
     */
    public function list(array $filters = []): Collection
    {
        $project = ! empty($filters['project']) ? $this->projects->find((string) $filters['project']) : null;
        $statuses = array_map($this->status(...), array_filter((array) ($filters['status'] ?? [])));
        $assignee = $filters['assignee'] ?? null;
        $q = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 200);

        return Task::query()
            ->with(['project', 'assignee'])
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->when($project !== null, fn ($w) => $w->where('tasks.project_id', $project->id), fn ($w) => $w->whereNull('projects.archived_at'))
            ->when(! empty($filters['archived']), fn ($w) => $w->whereNotNull('tasks.archived_at'), fn ($w) => $w->whereNull('tasks.archived_at'))
            ->when($statuses !== [], fn ($w) => $w->whereIn('tasks.status', $statuses))
            ->when($assignee instanceof User, fn ($w) => $w->where('tasks.assignee_id', $assignee->id))
            ->when($assignee === 'none', fn ($w) => $w->whereNull('tasks.assignee_id'))
            ->when($q !== '', fn ($w) => $w->whereIn('tasks.id', $this->matching($q)))
            ->orderBy('projects.key')
            ->orderByRaw($this->statusOrder())
            ->orderBy('tasks.position')
            ->orderBy('tasks.id')
            ->select('tasks.*')
            ->get();
    }

    /**
     * The tasks with these words in title, description or notes, the most
     * relevant first instead of in the order of the board.
     *
     * @return Collection<int, Task>
     */
    public function search(string $q): Collection
    {
        $order = array_flip($this->matching($q));

        return $this->list(['q' => $q])->sortBy(fn (Task $task) => $order[$task->id] ?? PHP_INT_MAX)->values();
    }

    /**
     * What a person has open, starting from what they are doing.
     *
     * @return Collection<int, Task>
     */
    public function openOf(User $user): Collection
    {
        $order = ['doing', 'review', 'todo'];

        return $this->list(['assignee' => $user, 'status' => $order])
            ->sortBy(fn (Task $task) => array_search($task->status, $order, true))->values();
    }

    /**
     * The tasks that mention an entry or a document, in their text or in a note.
     *
     * @return Collection<int, Task>
     */
    public function mentioning(string $address): Collection
    {
        return Task::query()->active()->with('project')->whereIn('id', $this->containing($address))->orderByDesc('updated_at')->get();
    }

    public function find(string $address): Task
    {
        return $this->lookup($address, lock: false);
    }

    /**
     * Who a task can be assigned to: active, and able to write.
     *
     * @return SupportCollection<int, User>
     */
    public function people(): SupportCollection
    {
        return User::query()->where('is_active', true)->orderBy('name')->get()->filter->canWrite()->values()->toBase();
    }

    /**
     * The person a task can go to, from what people and agents write: the email,
     * the full name, or a part of the name that only one person has. Only who is
     * active and can write.
     */
    public function person(string $who): User
    {
        $who = mb_strtolower(trim($who));
        $people = $this->people();
        $matches = $who === '' ? collect() : $people->filter(fn (User $user) => in_array($who, [mb_strtolower($user->email), mb_strtolower($user->name)], true));

        if ($matches->isEmpty() && $who !== '') {
            $matches = $people->filter(fn (User $user) => str_contains(mb_strtolower($user->name), $who));
        }

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $names = ($matches->isEmpty() ? $people : $matches)->pluck('name')->implode(', ');

        throw new HttpException(422, $matches->isEmpty()
            ? __('nobody called «:who» can work on a task (who can: :people)', ['who' => $who, 'people' => $names])
            : __('«:who» can be more than one person (:people): write the email', ['who' => $who, 'people' => $names]));
    }

    // ---------- writing ----------

    /** A new task, at the bottom of its column. `$data`: title, description, status (backlog), assignee (a User). */
    public function create(string $projectKey, array $data, string $author, ?User $user): Task
    {
        return DB::transaction(function () use ($projectKey, $data, $author, $user) {
            $project = $this->activeProject($this->projects->find($projectKey));
            $status = $this->status($data['status'] ?? 'backlog');
            $assignee = $this->assignable($data['assignee'] ?? null);

            $project->increment('last_number');

            $task = Task::query()->create([
                'project_id' => $project->id,
                'number' => $project->last_number,
                'title' => $this->projects->line($data['title'] ?? null, 'title', self::MAX_TITLE),
                'description' => $this->text($data['description'] ?? '', 'description', self::MAX_DESCRIPTION),
                'status' => $status,
                'assignee_id' => $assignee?->id,
                'done_at' => $status === 'done' ? now() : null,
                'author' => $author,
                'author_id' => $user?->id,
            ]);

            $this->place($task, null);
            $this->record($task, 'create', $author, $user);

            return $task->load(['project', 'assignee']);
        });
    }

    /**
     * Changes a task. Fields that are not in `$data` keep their value: title
     * and description (they need `version`), status, assignee (a User, or null
     * for nobody).
     *
     * `before` is the address of the task to put it in front of, in the same
     * column; with `before` null and present it goes to the bottom. Without it
     * the task keeps its place, or goes to the bottom of the new column (to the
     * top of «done», so the last one finished is the first one seen).
     *
     * @return array{task: Task, changed: bool}
     */
    public function update(string $address, array $data, string $author, ?User $user): array
    {
        return DB::transaction(function () use ($address, $data, $author, $user) {
            $task = $this->changeable($address);
            $changes = [];

            $texts = array_filter([
                'title' => array_key_exists('title', $data) ? $this->projects->line($data['title'], 'title', self::MAX_TITLE) : null,
                'description' => array_key_exists('description', $data) ? $this->text($data['description'], 'description', self::MAX_DESCRIPTION) : null,
            ], fn ($value) => $value !== null);

            foreach ($texts as $field => $value) {
                if ($value !== $task->{$field}) {
                    $changes[$field] = [$task->{$field}, $value];
                }
            }

            // A version that was sent is always checked; without one, only moving and assigning are possible.
            if ($changes !== [] || ! empty($data['version'])) {
                $this->checkVersion($task, $data['version'] ?? null);
            }

            $task->fill($texts);
            $changes !== [] && $task->version++;

            if (array_key_exists('assignee', $data)) {
                $assignee = $this->assignable($data['assignee']);

                if ($assignee?->id !== $task->assignee_id) {
                    $changes['assignee'] = [$task->assignee?->name, $assignee?->name];
                    $task->assignee()->associate($assignee);
                }
            }

            $status = array_key_exists('status', $data) ? $this->status($data['status']) : $task->status;

            if ($status !== $task->status) {
                $changes['status'] = [$task->status, $status];
                $this->setStatus($task, $status);
            }

            $task->save();

            $moved = false;

            if (array_key_exists('before', $data)) {
                $moved = $this->place($task, $data['before']);
            } elseif (isset($changes['status'])) {
                $this->place($task, null, top: $status === 'done');
            }

            if ($changes !== []) {
                $event = match (true) {
                    isset($changes['title']) || isset($changes['description']) => 'update',
                    isset($changes['status']) => 'move',
                    default => 'assign',
                };
                $this->record($task, $event, $author, $user, changes: $changes);
            }

            return ['task' => $task->load(['project', 'assignee']), 'changed' => $changes !== [] || $moved];
        });
    }

    /**
     * Takes a task for this person and moves it to «doing»: the one at
     * `$address`, or the next one. The next one is the first in «todo» assigned
     * to them, else the first assigned to nobody, in one project or in all the
     * active ones. Null when there is nothing to take.
     *
     * A task that someone else has is never taken away from them: it is
     * assigned again first, which is a decision of people.
     *
     * @return array{task: Task, changed: bool}|null
     */
    public function take(User $user, string $author, ?string $address = null, ?string $projectKey = null): ?array
    {
        $this->assignable($user);

        return DB::transaction(function () use ($user, $author, $address, $projectKey) {
            $task = $address !== null ? $this->changeable($address) : $this->next($user, $projectKey);

            if ($task === null) {
                return null;
            }

            if ($task->assignee_id !== null && $task->assignee_id !== $user->id) {
                throw new HttpException(409, __('the task :address is assigned to :name: assign it again before taking it', ['address' => $task->address(), 'name' => $task->assignee->name]));
            }

            if ($task->status === 'done') {
                throw new HttpException(409, __('the task :address is done: move it back before taking it', ['address' => $task->address()]));
            }

            $changes = array_filter([
                'assignee' => $task->assignee_id === null ? [null, $user->name] : null,
                'status' => $task->status !== 'doing' ? [$task->status, 'doing'] : null,
            ]);

            if ($changes !== []) {
                $task->assignee()->associate($user);

                if (isset($changes['status'])) {
                    $this->setStatus($task, 'doing');
                }

                $task->save();
                isset($changes['status']) && $this->place($task, null);
                $this->record($task, 'take', $author, $user, changes: $changes);
            }

            return ['task' => $task->load(['project', 'assignee']), 'changed' => $changes !== []];
        });
    }

    /** A note at the end of the story of the task: a question, a finding, what is left for whoever continues. */
    public function note(string $address, mixed $text, string $author, ?User $user): TaskEvent
    {
        $body = $this->text($text, 'note', self::MAX_NOTE);

        if ($body === '') {
            throw new HttpException(422, __(':field required', ['field' => __('note')]));
        }

        return DB::transaction(function () use ($address, $body, $author, $user) {
            $task = $this->changeable($address);
            $task->touch();

            return $this->record($task, 'note', $author, $user, body: $body);
        });
    }

    /** @return array{task: Task, changed: bool} */
    public function setArchived(string $address, bool $archived, string $author, ?User $user): array
    {
        return DB::transaction(function () use ($address, $archived, $author, $user) {
            $task = $this->lookup($address, lock: true);
            $this->activeProject($task->project);

            if (($task->archived_at !== null) === $archived) {
                return ['task' => $task, 'changed' => false];
            }

            $task->update(['archived_at' => $archived ? now() : null]);
            $archived || $this->place($task, null);
            $this->record($task, $archived ? 'archive' : 'restore', $author, $user);

            return ['task' => $task, 'changed' => true];
        });
    }

    /**
     * The open tasks of someone who cannot work on them any more are assigned to
     * nobody, where they are. The ones that are done keep their name.
     *
     * @return int how many
     */
    public function release(User $person, string $author, ?User $user): int
    {
        return DB::transaction(function () use ($person, $author, $user) {
            $tasks = Task::query()->where('assignee_id', $person->id)->where('status', '!=', 'done')->lockForUpdate()->get();

            foreach ($tasks as $task) {
                $task->update(['assignee_id' => null]);
                $this->record($task, 'assign', $author, $user, changes: ['assignee' => [$person->name, null]]);
            }

            return $tasks->count();
        });
    }

    // ---------- internals ----------

    /**
     * The ids of the tasks where the words are, by relevance: first the ones with
     * them in title and description, then in a note. Like the entries: the
     * full-text index first, and a plain search when it finds nothing.
     *
     * @return list<int>
     */
    private function matching(string $q): array
    {
        $match = DB::getDriverName() === 'sqlite' ? FullText::query($q) : null;
        $ids = [];

        if ($match !== null) {
            $ids = [
                ...DB::table('tasks_fts')->whereRaw('tasks_fts MATCH ?', [$match])->orderByRaw('bm25(tasks_fts, 6.0, 1.0)')->pluck('rowid'),
                ...DB::table('task_events_fts')->join('task_events', 'task_events.id', '=', 'task_events_fts.rowid')
                    ->whereRaw('task_events_fts MATCH ?', [$match])->orderByRaw('bm25(task_events_fts)')->pluck('task_events.task_id'),
            ];
        }

        return array_values(array_unique($ids !== [] ? $ids : $this->containing($q)));
    }

    /** @return list<int> the tasks with exactly this text in title, description or notes */
    private function containing(string $text): array
    {
        $needle = '%'.addcslashes($text, '\\%_').'%';

        return Task::query()
            ->whereRaw("title like ? escape '\\'", [$needle])
            ->orWhereRaw("description like ? escape '\\'", [$needle])
            ->orWhereExists(fn ($w) => $w->from('task_events')->whereColumn('task_events.task_id', 'tasks.id')->whereRaw("task_events.body like ? escape '\\'", [$needle]))
            ->pluck('id')->all();
    }

    private function next(User $user, ?string $projectKey): ?Task
    {
        $project = $projectKey !== null ? $this->activeProject($this->projects->find($projectKey)) : null;

        return Task::query()
            ->with(['project', 'assignee'])
            ->active()
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->when($project !== null, fn ($q) => $q->where('project_id', $project->id))
            ->where('status', 'todo')
            ->where(fn ($q) => $q->whereNull('assignee_id')->orWhere('assignee_id', $user->id))
            ->orderByRaw('assignee_id is null')
            ->orderBy('position')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
    }

    private function lookup(string $address, bool $lock): Task
    {
        if (preg_match(self::ADDRESS_PATTERN, strtoupper(trim($address)), $m) !== 1) {
            throw new HttpException(422, __('invalid task «:address»: use the project key and the number, for example «WEB-12»', ['address' => $address]));
        }

        $project = $this->projects->find($m[1]);
        $task = Task::query()->with(['project', 'assignee'])->where('project_id', $project->id)->where('number', (int) $m[2])
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();

        if ($task === null) {
            throw new HttpException(404, __('task not found: :address', ['address' => "{$m[1]}-{$m[2]}"]));
        }

        return $task;
    }

    /** The task, locked, if it can be changed: neither it nor its project is archived. */
    private function changeable(string $address): Task
    {
        $task = $this->lookup($address, lock: true);
        $this->activeProject($task->project);

        if ($task->archived_at !== null) {
            throw new HttpException(409, __('the task :address is archived: restore it first', ['address' => $task->address()]));
        }

        return $task;
    }

    private function activeProject(Project $project): Project
    {
        if ($project->archived_at !== null) {
            throw $this->projects->archivedError($project);
        }

        return $project;
    }

    private function checkVersion(Task $task, mixed $version): void
    {
        if ($version === null || $version === '') {
            throw new HttpException(409, __('to change title or description of :address, read it and send them back with its version (now :version)', ['address' => $task->address(), 'version' => $task->version]));
        }

        if ((int) $version !== $task->version) {
            throw new HttpException(409, __('the task :address changed in the meantime (it is now at version :version): read it again before changing it', ['address' => $task->address(), 'version' => $task->version]));
        }
    }

    private function setStatus(Task $task, string $status): void
    {
        $task->status = $status;
        $task->done_at = $status === 'done' ? now() : null;
    }

    /**
     * Puts the task in its column, in front of another one or at one end, and
     * numbers the column again. The others do not count as changed.
     */
    private function place(Task $task, mixed $before, bool $top = false): bool
    {
        $ids = Task::query()->active()->where('project_id', $task->project_id)->where('status', $task->status)
            ->orderBy('position')->orderBy('id')->pluck('id');
        $others = $ids->reject(fn ($id) => $id === $task->id)->values();
        $index = $top ? 0 : $others->count();

        if ($before !== null && $before !== '') {
            $target = $this->lookup((string) $before, lock: false);
            $found = $others->search($target->id);

            if ($found === false) {
                throw new HttpException(422, __('the task :before is not in the same column as :address', ['before' => $target->address(), 'address' => $task->address()]));
            }

            $index = $found;
        }

        $order = $others->splice(0, $index)->push($task->id)->concat($others);

        foreach ($order as $i => $id) {
            DB::table('tasks')->where('id', $id)->where('position', '!=', $i + 1)->update(['position' => $i + 1]);
        }

        $task->position = $index + 1;
        $task->syncOriginalAttribute('position');

        return $order->all() !== $ids->all();
    }

    private function record(Task $task, string $event, string $author, ?User $user, ?string $body = null, ?array $changes = null): TaskEvent
    {
        return $task->events()->create([
            'event' => $event,
            'body' => $body,
            'changes' => $changes,
            'author' => $author,
            'author_id' => $user?->id,
        ]);
    }

    private function status(mixed $value): string
    {
        $status = is_string($value) ? strtolower(trim($value)) : '';

        if (! in_array($status, Task::STATUSES, true)) {
            throw new HttpException(422, __('invalid status: one of :statuses', ['statuses' => implode(', ', Task::STATUSES)]));
        }

        return $status;
    }

    private function assignable(?User $person): ?User
    {
        if ($person !== null && (! $person->is_active || ! $person->canWrite())) {
            throw new HttpException(422, __(':name cannot work on a task: they need an active account that can write', ['name' => $person->name]));
        }

        return $person;
    }

    private function text(mixed $value, string $field, int $max): string
    {
        $text = trim($this->memory->clean($value, $field));

        if (mb_strlen($text) > $max) {
            throw new HttpException(422, __(':field too long (at most :max characters)', ['field' => __($field), 'max' => $max]));
        }

        return $text;
    }

    private function statusOrder(): string
    {
        $cases = collect(Task::STATUSES)->map(fn ($status, $i) => "when '{$status}' then {$i}")->implode(' ');

        return "case tasks.status {$cases} end";
    }
}
