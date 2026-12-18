<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Your own account: your language, and the password the admin gave you. */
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
            'current_password.current_password' => __('The current password is not correct.'),
        ]);

        $user = $request->user();
        $user->changePassword($data['password']);
        // This device stays in, with the new password in its session and a new «remember me» cookie if it had one.
        Auth::login($user, $request->hasCookie(Auth::getRecallerName()));

        return back()->with('status', __('Password changed.'));
    }

    /** The language of the interface; empty means «the one of my browser». */
    public function locale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['nullable', Rule::in(array_keys(Locales::SUPPORTED))],
        ]);

        $request->user()->update(['locale' => $data['locale'] ?? null]);
        app()->setLocale(Locales::forRequest($request));

        return back()->with('status', __('Language saved.'));
    }

    /** Before logging in: the language picked on the login page, kept in a cookie for a year. */
    public function guestLocale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(array_keys(Locales::SUPPORTED))],
        ]);

        return back()->withCookie(cookie('locale', $data['locale'], 60 * 24 * 365));
    }
}
