<?php

namespace App\Http\Middleware;

use App\Services\DemoSite;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public demo (MIZAREL_DEMO=true): whoever opens it is the same visitor, who
 * can only read, without logging in. Nothing can be changed, whatever the role
 * or the route: every request that is not a read stops here, except the choice
 * of the language, which stays in a cookie of the browser.
 *
 * It runs before the routes ask who is logged in (see the priority in bootstrap/app.php).
 */
class DemoMode
{
    private const REQUESTS_PER_MINUTE = 120;

    /** Pages about an account, which the visitor does not have. */
    private const CLOSED = ['account', 'login', 'invite.show'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mizarel.demo')) {
            return $next($request);
        }

        $key = 'demo:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, self::REQUESTS_PER_MINUTE), 429);
        RateLimiter::hit($key, 60);

        $visitor = DemoSite::visitor();
        abort_if($visitor === null, 503, 'The demo is being prepared.');
        Auth::guard('web')->setUser($visitor);

        return $this->noindex($this->answer($request, $next));
    }

    private function answer(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            return $request->routeIs('locale') ? $next($request) : $this->refuse($request);
        }

        // The site links here with ?lang=it: the choice goes in the cookie, the address stays clean.
        if (Locales::supports($language = $request->string('lang')->value())) {
            return redirect($request->fullUrlWithoutQuery('lang'))->withCookie(cookie('locale', $language, 60 * 24 * 365));
        }

        return $request->routeIs(...self::CLOSED) ? redirect()->route('home') : $next($request);
    }

    private function refuse(Request $request): Response
    {
        app()->setLocale(Locales::forRequest($request));
        $message = __('This is a demo: you can look at everything, but not change it.');

        abort_if($request->expectsJson() && ! $request->hasHeader('X-Inertia'), 403, $message);

        // 303: the browser follows with a GET, also after a PUT or a DELETE.
        return redirect()->back(303, [], route('home'))->withErrors(['demo' => $message]);
    }

    /** The invented team must not show up in the search engines. */
    private function noindex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
