<?php

namespace App\Http\Controllers;

use App\Models\MemoryEntry;
use App\Models\Task;
use App\Services\Activity;
use App\Services\Tasks\TaskStore;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/** The home page: what Mizarel holds, what changed lately, where to go. */
class HomeController extends Controller
{
    private const TASKS_SHOWN = 6;

    public function __invoke(Request $request, Activity $activity, TaskStore $tasks): Response
    {
        $mine = $tasks->openOf($request->user());

        return Inertia::render('Home', [
            'stats' => [
                'agents' => PersonalAccessToken::query()->where('last_used_at', '>=', now()->subDays(7))->distinct()->count('tokenable_id'),
                ...$activity->summary(7),
            ],
            'tasks' => [
                'total' => $mine->count(),
                'items' => $mine->take(self::TASKS_SHOWN)->loadCount(['events as notes_count' => fn ($q) => $q->where('event', 'note')])->map(fn (Task $task) => Present::task($task)),
            ],
            'always' => MemoryEntry::query()->active()->where('always', true)->with('scope')->orderBy('position')->get()
                ->map(fn (MemoryEntry $entry) => Present::entry($entry)),
            'recent' => $activity->recent(10)->map(fn (array $event) => Present::event($event)),
        ]);
    }
}
