<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\Task;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Services\Memory\Review;
use App\Services\Tasks\TaskStore;
use App\Support\LineDiff;
use App\Support\Markdown;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** The pages of the memory: list with search, an entry with its history, the form. */
class MemoryController extends Controller
{
    public function __construct(private readonly MemoryStore $store) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'scope' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', 'in:'.implode(',', MemoryEntry::TYPES)],
            'author_id' => ['nullable', 'integer'],
            'archived' => ['nullable', 'boolean'],
        ]);

        $q = trim((string) ($filters['q'] ?? ''));
        $entries = $this->store->list($filters)
            ->map(fn (MemoryEntry $entry) => Present::entry($entry, $q !== '' ? SearchController::snippet($entry->body, $q) : null))
            ->values();

        return Inertia::render('memory/Index', [
            'entries' => $entries,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'scope' => $filters['scope'] ?? '',
                'type' => $filters['type'] ?? '',
                'author_id' => (string) ($filters['author_id'] ?? ''),
                'archived' => ! empty($filters['archived']),
            ],
            'types' => MemoryEntry::TYPES,
            'authors' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(string $scope, string $name): InertiaResponse
    {
        [$entry, $versions] = $this->store->history("{$scope}/{$name}");
        $address = $entry->address();
        $needle = '%'.addcslashes($address, '\\%_').'%';

        // What changed in each version: the diff from that version to the one after it.
        $newerBody = $entry->body;
        $newerDescription = $entry->description;
        $history = $versions->map(function ($version) use (&$newerBody, &$newerDescription) {
            $item = Present::entryVersion($version, LineDiff::compare($version->body, $newerBody), $newerDescription);
            $newerBody = $version->body;
            $newerDescription = $version->description;

            return $item;
        })->values();

        return Inertia::render('memory/Show', [
            'entry' => Present::entryFull($entry) + [
                'reviewedAt' => Present::date($entry->reviewed_at),
                'reviewedBy' => $entry->reviewed_by ? Present::author($entry->reviewed_by) : null,
                'stale' => $entry->archived_at === null && app(Review::class)->isStale($entry),
            ],
            'similar' => app(Review::class)->similarTo($entry->name, $entry->description, $entry->id, scopeId: $entry->scope_id)->take(5)
                ->map(fn ($row) => ['address' => $row['entry']->address(), 'title' => $row['entry']->description, 'url' => route('memory.show', [$row['entry']->scope->key, $row['entry']->name])])
                ->values(),
            'history' => $history,
            'cites' => collect(Markdown::citedAddresses($entry->body))
                ->reject(fn ($cited) => $cited === $address)
                ->map(fn ($cited) => ['address' => $cited, 'url' => Markdown::url($cited)])
                ->values(),
            'citedBy' => [
                ...MemoryEntry::query()->active()->with('scope')->where('id', '!=', $entry->id)->whereRaw("body like ? escape '\\'", [$needle])->get()
                    ->map(fn ($other) => ['address' => $other->address(), 'title' => $other->description, 'kind' => 'entry', 'url' => route('memory.show', [$other->scope->key, $other->name])]),
                ...Document::query()->active()->with('scope')->where('kind', 'text')->whereRaw("body like ? escape '\\'", [$needle])->get()
                    ->map(fn ($document) => ['address' => $document->address(), 'title' => $document->title, 'kind' => 'document', 'url' => route('documents.show', [$document->scope->key, $document->slug])]),
                ...app(TaskStore::class)->mentioning($address)
                    ->map(fn (Task $task) => ['address' => $task->address(), 'title' => $task->title, 'kind' => 'task', 'url' => route('tasks.show', $task->address())]),
            ],
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        return Inertia::render('memory/Form', [
            'entry' => null,
            'scope' => (string) $request->query('scope', Scope::SHARED),
            'types' => MemoryEntry::TYPES,
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validated($request);

        return $this->attempt(function () use ($request, $data) {
            if (MemoryEntry::query()->where('scope_id', $this->store->scope($data['scope'])->id)->where('name', strtolower(trim($data['name'])))->exists()) {
                return back()->withInput()->withErrors(['name' => __('An entry with this address already exists.')]);
            }

            $entry = $this->store->save([...$this->payload($data), 'address' => $data['scope'].'/'.$data['name']], $this->store->author(null, $request->user()), $request->user())['entry'];

            return redirect()->route('memory.show', [$entry->scope->key, $entry->name])->with('status', __('Entry created.'));
        });
    }

    public function edit(string $scope, string $name): InertiaResponse
    {
        return Inertia::render('memory/Form', [
            'entry' => Present::entryFull($this->store->find("{$scope}/{$name}")),
            'scope' => $scope,
            'types' => MemoryEntry::TYPES,
        ]);
    }

    public function update(Request $request, string $scope, string $name): Response
    {
        $data = $this->validated($request, editing: true);

        return $this->attempt(function () use ($request, $data, $scope, $name) {
            $target = $data['scope'].'/'.$data['name'];
            $result = $this->store->save([
                ...$this->payload($data),
                'address' => "{$scope}/{$name}",
                'version' => $data['version'],
                'move_to' => $target !== "{$scope}/{$name}" ? $target : null,
            ], $this->store->author(null, $request->user()), $request->user());

            $entry = $result['entry'];

            return redirect()->route('memory.show', [$entry->scope->key, $entry->name])
                ->with('status', $result['changed'] ? __('Entry updated.') : __('No changes.'));
        });
    }

    public function archive(Request $request, string $scope, string $name): Response
    {
        $restore = $request->boolean('restore');

        return $this->attempt(function () use ($request, $scope, $name, $restore) {
            $this->store->setArchived("{$scope}/{$name}", ! $restore, $this->store->author(null, $request->user()), $request->user());

            return redirect()->route('memory.show', [$scope, $name])->with('status', $restore ? __('Entry restored.') : __('Entry archived.'));
        });
    }

    private function validated(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'scope' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', 'in:'.implode(',', MemoryEntry::TYPES)],
            'description' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string'],
            'always' => ['nullable', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'version' => [$editing ? 'required' : 'nullable', 'integer'],
        ]);
    }

    private function payload(array $data): array
    {
        return [
            'type' => $data['type'],
            'description' => $data['description'],
            'body' => $data['body'],
            'always' => (bool) ($data['always'] ?? false),
            'position' => $data['position'] ?? null,
        ];
    }
}
