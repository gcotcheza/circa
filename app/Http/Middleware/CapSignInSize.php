<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Exceptions\PostTooLargeException;

/**
 * A sign-in is two short fields. Set on the route itself.
 * See docs/rationale-app.md § "Signing in".
 */
final class CapSignInSize
{
    public const int MAX_BYTES = 16 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        // php-fpm reads no further than this number, so a body cannot be longer than it says.
        if ((int) $request->server('CONTENT_LENGTH') > self::MAX_BYTES) {
            throw new PostTooLargeException('This is too large for a sign-in.');
        }

        return $next($request);
    }
}
