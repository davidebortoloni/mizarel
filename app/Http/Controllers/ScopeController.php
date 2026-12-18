<?php

namespace App\Http\Controllers;

use App\Models\Scope;
use App\Services\Memory\ScopeStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The scopes, for whoever can write (ScopeStore): to reorganize the entries
 * one has to be able to make the scope they go to. The key never changes,
 * because addresses use it; an empty scope can be removed.
 */
class ScopeController extends Controller
{
    public function __construct(private readonly ScopeStore $scopes) {}

    public function index(): Response
    {
        return Inertia::render('Scopes', [
            'scopes' => Scope::tree()->load('parent')->loadCount(['entries', 'documents', 'children'])
                ->map(fn (Scope $scope) => [
                    ...$scope->only(['id', 'key', 'name', 'description', 'position', 'entries_count', 'documents_count', 'children_count']),
                    'parent' => $scope->parent?->key ?? '',
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (Scope::query()->where('key', strtolower(trim((string) $request->input('key'))))->exists()) {
            return back()->withErrors(['key' => __('A scope with this key already exists.')])->withInput();
        }

        return $this->saved(fn () => $this->scopes->save($request->only(['key', 'name', 'description', 'position', 'parent'])), 'created');
    }

    public function update(Request $request, Scope $scope): RedirectResponse
    {
        return $this->saved(fn () => $this->scopes->save([...$request->only(['name', 'description', 'position', 'parent']), 'key' => $scope->key]), 'updated');
    }

    public function destroy(Scope $scope): RedirectResponse
    {
        try {
            $this->scopes->remove($scope->key);
        } catch (HttpException $e) {
            return back()->withErrors(['scope' => $e->getMessage()]);
        }

        return back()->with('status', __('Scope :key removed.', ['key' => $scope->key]));
    }

    private function saved(callable $save, string $done): RedirectResponse
    {
        try {
            $result = $save();
        } catch (HttpException $e) {
            return back()->withErrors(['scope' => $e->getMessage()])->withInput();
        }

        return back()->with('status', $done === 'created'
            ? __('Scope :key created.', ['key' => $result['scope']->key])
            : __('Scope :key updated.', ['key' => $result['scope']->key]));
    }
}
