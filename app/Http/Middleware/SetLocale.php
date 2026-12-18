<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** The web pages speak the language of the person (or of their browser). */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(Locales::forRequest($request));

        return $next($request);
    }
}
