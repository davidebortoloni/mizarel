<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** The page behind an invitation link: the person chooses the password and is in. */
class InviteController extends Controller
{
    public function show(string $token): Response
    {
        $user = User::findByInvite($token);

        return Inertia::render('auth/Invite', [
            'token' => $token,
            'person' => $user ? ['name' => $user->name, 'email' => $user->email] : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = User::findByInvite($token);

        if ($user === null) {
            return back()->withErrors(['token' => 'Questo invito non è più valido: chiedine uno nuovo a un admin di Mizarel.']);
        }

        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(10)]]);

        $user->forceFill(['password' => $data['password'], 'invite_hash' => null, 'invite_expires_at' => null])->save();
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route('connect')->with('status', "Benvenuto in Mizarel, {$user->name}. Ora collega il tuo agente.");
    }
}
