<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Your own account: change the password the admin gave you. */
class AccountController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Account');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ], [
            'current_password.current_password' => 'La password attuale non è corretta.',
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Password cambiata.');
    }
}
