<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `role:admin` for the admin pages, `role:writer` for the pages that change something. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        $allowed = match ($role) {
            'admin' => $user?->isAdmin(),
            'writer' => $user?->canWrite(),
            default => false,
        };

        abort_unless($allowed, 403, 'Non hai i permessi per questa pagina.');

        return $next($request);
    }
}
