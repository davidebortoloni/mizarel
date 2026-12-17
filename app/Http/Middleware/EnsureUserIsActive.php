<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A deactivated user is out: no pages, and their key stops working. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();

                return redirect()->route('login')->withErrors(['email' => 'Questo utente è disattivato.']);
            }

            abort(403, 'utente disattivato');
        }

        return $next($request);
    }
}
