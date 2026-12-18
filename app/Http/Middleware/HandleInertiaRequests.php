<?php

namespace App\Http\Middleware;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Services\Memory\Review;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

/**
 * Inertia: the Vue frontend gets its pages from the same Laravel routes.
 * What every page needs is shared here: who is logged in, the scopes of the
 * sidebar with their counts, the message of the last action.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'locale' => $user->locale,
                    'canWrite' => $user->canWrite(),
                    'isAdmin' => $user->isAdmin(),
                ] : null,
            ],
            // The interface language and its translations, keyed by the English text (resources/js/lib/i18n.js).
            'locale' => $locale,
            'locales' => Locales::SUPPORTED,
            // An object also when empty (English), never a JSON list.
            'translations' => fn () => (object) Locales::translations($locale),
            'demo' => config('mizarel.demo'),
            'sourceUrl' => config('mizarel.source_url'),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            'navScopes' => fn () => $user ? $this->navScopes() : [],
            'reviewCount' => fn () => $user ? app(Review::class)->staleCount() : 0,
        ];
    }

    private function navScopes(): array
    {
        $entries = MemoryEntry::query()->active()->select('scope_id', DB::raw('count(*) as n'))->groupBy('scope_id')->pluck('n', 'scope_id');
        $documents = Document::query()->active()->select('scope_id', DB::raw('count(*) as n'))->groupBy('scope_id')->pluck('n', 'scope_id');

        // In tree order; a parent counts its sub-scopes too, because its lists show them.
        $scopes = Scope::tree();
        $keyOf = $scopes->pluck('key', 'id');
        $count = fn ($counts, Scope $scope) => (int) $scopes->filter(fn (Scope $s) => $s->id === $scope->id || $s->parent_id === $scope->id)
            ->sum(fn (Scope $s) => $counts[$s->id] ?? 0);

        return $scopes->map(fn (Scope $scope) => [
            'key' => $scope->key,
            'name' => $scope->name,
            'description' => $scope->description,
            'parent' => $scope->parent_id ? $keyOf[$scope->parent_id] : null,
            'entries' => $count($entries, $scope),
            'documents' => $count($documents, $scope),
        ])->all();
    }
}
