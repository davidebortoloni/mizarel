<?php

namespace App\Http\Controllers;

use App\Models\MemoryEntry;
use App\Services\Activity;
use App\Support\Present;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/** The home page: what Mizarel holds, what changed lately, where to go. */
class HomeController extends Controller
{
    public function __invoke(Activity $activity): Response
    {
        return Inertia::render('Home', [
            'stats' => [
                'agents' => PersonalAccessToken::query()->where('last_used_at', '>=', now()->subDays(7))->distinct()->count('tokenable_id'),
                ...$activity->summary(7),
            ],
            'always' => MemoryEntry::query()->active()->where('always', true)->with('scope')->orderBy('position')->get()
                ->map(fn (MemoryEntry $entry) => Present::entry($entry)),
            'recent' => $activity->recent(10)->map(fn (array $event) => Present::event($event)),
        ]);
    }
}
