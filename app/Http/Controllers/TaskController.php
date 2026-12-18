<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Services\Tasks\TaskStore;
use App\Support\Markdown;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The page of a task, and what the board and that page do to it (TaskStore). */
class TaskController extends Controller
{
    public function __construct(
        private readonly TaskStore $tasks,
        private readonly MemoryStore $memory,
    ) {}

    public function show(string $address): Response
    {
        $task = $this->tasks->find($address);
        $events = fn () => $task->events()->get();

        return Inertia::render('tasks/Show', [
            'task' => fn () => Present::taskFull($task->load('project.scope')),
            'events' => fn () => $events()->map(fn (TaskEvent $event) => Present::taskEvent($event)),
            'cites' => fn () => collect(Markdown::citedAddresses($task->description."\n".$events()->pluck('body')->implode("\n")))
                ->map(fn (string $cited) => ['address' => $cited, 'url' => Markdown::url($cited)]),
            'statuses' => Task::STATUSES,
            'people' => fn () => $this->tasks->people()->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name]),
        ]);
    }

    public function store(Request $request, string $key): HttpResponse
    {
        return $this->attempt(function () use ($request, $key) {
            $this->tasks->create($key, $this->data($request, ['title', 'description', 'status']), $this->author($request), $request->user());

            return back();
        });
    }

    /** Text, status and assignee: only what is sent. */
    public function update(Request $request, string $address): HttpResponse
    {
        return $this->attempt(function () use ($request, $address) {
            $data = $this->data($request, ['title', 'description', 'version', 'status', 'before']);
            $this->tasks->update($address, $data, $this->author($request), $request->user());

            return back();
        });
    }

    public function note(Request $request, string $address): HttpResponse
    {
        return $this->attempt(function () use ($request, $address) {
            $this->tasks->note($address, $request->input('text'), $this->author($request), $request->user());

            return back();
        });
    }

    public function archive(Request $request, string $address): HttpResponse
    {
        return $this->attempt(function () use ($request, $address) {
            $restore = $request->boolean('restore');
            $task = $this->tasks->setArchived($address, ! $restore, $this->author($request), $request->user())['task'];

            return back()->with('status', $restore ? __('Task :address restored.', ['address' => $task->address()]) : __('Task :address archived.', ['address' => $task->address()]));
        });
    }

    /** The fields that were sent, also when empty (Laravel turns an empty text into null). */
    private function data(Request $request, array $fields): array
    {
        $data = $request->only($fields);

        if (array_key_exists('description', $data)) {
            $data['description'] ??= '';
        }

        if ($request->has('assignee')) {
            $data['assignee'] = $request->input('assignee') === null ? null : User::query()->findOr((int) $request->input('assignee'), fn () => throw new HttpException(422, __('This person is no longer there.')));
        }

        return $data;
    }

    private function author(Request $request): string
    {
        return $this->memory->author(null, $request->user());
    }
}
