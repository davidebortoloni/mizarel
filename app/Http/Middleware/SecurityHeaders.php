<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers every answer carries, whatever serves Mizarel (nginx, the Docker
 * image, `php artisan serve`): no framing by other sites, no guessing of the
 * content type, no full address sent to other sites. A header already set by
 * the controller (the inline files) is left as it is.
 *
 * The HTML pages also get a Content Security Policy: scripts only from Mizarel
 * itself (the inline ones with the nonce of the request), no plugins, no forms
 * or frames towards other sites, and pictures only from Mizarel unless
 * MIZAREL_CSP_IMG_SRC lists other hosts (a picture from another site in an
 * entry would tell that site who reads it, and when).
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (! $response->headers->has('Content-Security-Policy') && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // While `npm run dev` runs, the scripts and styles come from the Vite server, which also talks over a websocket.
        $dev = Vite::isRunningHot() ? rtrim(file_get_contents(Vite::hotFile())) : '';
        $devSocket = $dev !== '' ? preg_replace('#^http#', 'ws', $dev) : '';
        $images = trim((string) config('mizarel.csp_img_src'));

        $directives = [
            'default-src' => "'self'",
            'script-src' => trim("'self' 'nonce-{$nonce}' {$dev}"),
            'style-src' => trim("'self' 'unsafe-inline' {$dev}"),
            'img-src' => trim("'self' data: blob: {$images}"),
            'font-src' => "'self' data:",
            'connect-src' => trim("'self' {$dev} {$devSocket}"),
            'frame-src' => "'self'",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'self'",
        ];

        return collect($directives)->map(fn ($value, $name) => "{$name} {$value}")->implode('; ');
    }
}
