<?php

namespace App\Http\Controllers;

use Closure;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class Controller
{
    /**
     * Runs a change on a store: its errors (409 «changed in the meantime»,
     * 422 «name not valid»…) go back to the form, which keeps what was typed.
     */
    protected function attempt(Closure $callback): Response
    {
        try {
            return $callback();
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 404 || $e->getStatusCode() === 403) {
                throw $e;
            }

            return back()->withInput()->withErrors(['store' => $e->getMessage()]);
        }
    }
}
