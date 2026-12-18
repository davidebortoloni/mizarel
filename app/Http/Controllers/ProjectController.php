<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Scope;
use App\Models\Task;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The projects and their boards (ProjectStore, TaskStore). */
class ProjectController extends Controller
{
    /** The finished tasks shown on the board; all of them with ?done=all. */
    private const DONE_SHOWN = 20;

    public function __construct(
        private readonly ProjectStore $projects,
        private readonly TaskStore $tasks,
    ) {}

    public function index(Request $request): Response
    {
        $archived = $request->boolean('archived');
        $projects = $this->projects->list($archived);
        $counts = Task::query()->active()->whereIn('project_id', $projects->pluck('id'))
            ->selectRaw('project_id, status, count(*) as n')->groupBy('project_id', 'status')->get()->groupBy('project_id');

        return Inertia::render('projects/Index', [
            'projects' => $projects->map(fn (Project $project) => Present::project($project) + [
                'counts' => ($counts[$project->id] ?? collect())->pluck('n', 'status'),
            ]),
            'scopes' => $this->scopes(),
            'archived' => $archived,
            'archivedCount' => Project::query()->whereNotNull('archived_at')->count(),
        ]);
    }

    public function show(Request $request, string $key): Response
    {
        $project = $this->projects->find($key);
        $all = $request->query('done') === 'all';

        return Inertia::render('projects/Board', [
            'project' => Present::project($project),
            'statuses' => Task::STATUSES,
            // Asked again every few seconds by the page: agents move the tasks while one looks at it.
            'columns' => function () use ($project, $all) {
                $tasks = $this->tasks->list(['project' => $project->key])
                    ->loadCount(['events as notes_count' => fn ($q) => $q->where('event', 'note')])
                    ->groupBy('status');

                return collect(Task::STATUSES)->mapWithKeys(function (string $status) use ($tasks, $all) {
                    $column = $tasks[$status] ?? collect();

                    return [$status => [
                        'total' => $column->count(),
                        'tasks' => ($status === 'done' && ! $all ? $column->take(self::DONE_SHOWN) : $column)->map(Present::task(...))->values(),
                    ]];
                });
            },
            'people' => fn () => $this->tasks->people()->map(fn ($user) => ['id' => $user->id, 'name' => $user->name]),
            'scopes' => fn () => $this->scopes(),
        ]);
    }

    public function store(Request $request): HttpResponse
    {
        $data = $request->only(['key', 'name', 'description', 'scope']);

        if (Project::query()->where('key', strtoupper(trim((string) ($data['key'] ?? ''))))->exists()) {
            return back()->withErrors(['key' => __('A project with this key already exists.')])->withInput();
        }

        return $this->attempt(fn () => redirect()->route('projects.show', $this->projects->save($data)['project']->key));
    }

    public function update(Request $request, string $key): HttpResponse
    {
        return $this->attempt(function () use ($request, $key) {
            $project = $this->projects->save([...$request->only(['name', 'description', 'scope']), 'key' => $this->projects->find($key)->key])['project'];

            return back()->with('status', __('Project :key updated.', ['key' => $project->key]));
        });
    }

    public function archive(Request $request, string $key): HttpResponse
    {
        return $this->attempt(function () use ($request, $key) {
            $restore = $request->boolean('restore');
            $project = $this->projects->setArchived($key, ! $restore)['project'];

            return back()->with('status', $restore ? __('Project :key restored.', ['key' => $project->key]) : __('Project :key archived.', ['key' => $project->key]));
        });
    }

    private function scopes(): array
    {
        return Scope::tree()->map(fn (Scope $scope) => ['key' => $scope->key, 'name' => $scope->name, 'nested' => $scope->parent_id !== null])->all();
    }
}
