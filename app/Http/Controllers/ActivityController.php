<?php

namespace App\Http\Controllers;

use App\Services\Activity;
use App\Services\McpUsage;
use App\Support\Present;
use Inertia\Inertia;
use Inertia\Response;

/** Everything that changed lately, by people and by their agents. */
class ActivityController extends Controller
{
    public function __invoke(Activity $activity, McpUsage $usage): Response
    {
        return Inertia::render('Activity', [
            'events' => $activity->recent(150)->map(fn (array $event) => Present::event($event))->values(),
            'summary' => $activity->summary(7),
            'usage' => $usage->summary(7),
        ]);
    }
}
