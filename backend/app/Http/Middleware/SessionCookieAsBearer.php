<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pictures, players and PDF frames ask for their file without an
 * Authorization header, but the browser sends the cookie where TYDAL's screens
 * keep their session token (VITE_AUTH_COOKIE there, AUTH_COOKIE here). Only
 * for reading files (GET /storage): everything else asks for the header, which
 * another site can't send.
 */
class SessionCookieAsBearer
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get((string) config('tydal.auth_cookie'));

        if (! $request->bearerToken() && is_string($token) && $token !== '') {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        return $next($request);
    }
}
