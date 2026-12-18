<?php

namespace App\Http\Controllers;

use App\Models\MemoryEntry;
use App\Services\Memory\MemoryStore;
use App\Services\Memory\Review;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** «To review»: entries nobody touched for a while, and entries that look like each other. */
class ReviewController extends Controller
{
    public function index(Review $review): InertiaResponse
    {
        return Inertia::render('Review', [
            'stale' => $review->stale()->map(fn (MemoryEntry $entry) => Present::entry($entry) + [
                'lastSeen' => Present::date(Review::lastSeen($entry)),
            ]),
            'duplicates' => $review->duplicates()->map(fn (array $pair) => [
                'a' => Present::entry($pair['a']),
                'b' => Present::entry($pair['b']),
                'score' => round($pair['score'] * 100),
            ]),
            'days' => config('mizarel.review_after_days'),
        ]);
    }

    public function confirm(Request $request, MemoryStore $store, string $scope, string $name): Response
    {
        return $this->attempt(function () use ($request, $store, $scope, $name) {
            $entry = $store->confirm("{$scope}/{$name}", $store->author(null, $request->user()));

            return back()->with('status', __('Confirmed: :address is still valid.', ['address' => $entry->address()]));
        });
    }
}
