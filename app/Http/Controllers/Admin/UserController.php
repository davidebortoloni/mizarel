<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Tasks\TaskStore;
use App\Support\Locales;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The people of the team. The admin makes the account and passes on the
 * temporary password, shown once; the person changes it from «My account».
 * Deactivating someone also revokes their keys.
 */
class UserController extends Controller
{
    public function index(): Response
    {
        $lastUse = PersonalAccessToken::query()->where('tokenable_type', User::class)
            ->selectRaw('tokenable_id, max(last_used_at) as last_used_at')->groupBy('tokenable_id')->pluck('last_used_at', 'tokenable_id');
        $written = MemoryEntry::query()->whereNotNull('author_id')->selectRaw('author_id, count(*) as n')->groupBy('author_id')->pluck('n', 'author_id');

        return Inertia::render('admin/Users', [
            'users' => User::query()->orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'isActive' => $user->is_active,
                'lastUsedAt' => isset($lastUse[$user->id]) ? Carbon::parse($lastUse[$user->id])->toIso8601String() : null,
                'written' => (int) ($written[$user->id] ?? 0),
                'invitePending' => $user->hasPendingInvite(),
                'inviteExpiresAt' => $user->hasPendingInvite() ? $user->invite_expires_at->toIso8601String() : null,
            ]),
            'roles' => User::ROLES,
            'invite' => session('invite'),
            'memoryLanguage' => Locales::memory(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(User::ROLES)],
        ]);

        // A random password nobody knows: the person chooses theirs from the invitation.
        $user = User::query()->create([...$data, 'password' => Str::password(40), 'is_active' => true]);

        return $this->withInvite($user);
    }

    public function update(Request $request, User $user, TaskStore $tasks): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(User::ROLES)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $active = (bool) ($data['is_active'] ?? false);

        if ($user->is($request->user()) && ($data['role'] !== 'admin' || ! $active)) {
            return back()->withErrors(['store' => __('You cannot remove your own admin role or deactivate yourself.')]);
        }

        $user->update(['role' => $data['role'], 'is_active' => $active]);

        if (! $active) {
            $user->tokens()->delete();
        }

        // Whoever cannot write any more cannot finish their tasks: they go back to the team.
        if (! $active || ! $user->canWrite()) {
            $tasks->release($user, $request->user()->name, $request->user());
        }

        return back()->with('status', __('Updated: :name.', ['name' => $user->name]));
    }

    /** A new invitation, also for someone who forgot the password: the old link stops working. */
    public function invite(User $user): RedirectResponse
    {
        return $this->withInvite($user);
    }

    private function withInvite(User $user): RedirectResponse
    {
        $url = $user->invite();

        return redirect()->route('admin.users')->with('invite', [
            'name' => $user->name,
            'url' => $url,
            'expiresAt' => $user->invite_expires_at->toIso8601String(),
        ]);
    }
}
