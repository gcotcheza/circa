<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\Middleware\StartSession as FrameworkStartSession;

/**
 * Notes no last address for a visitor who is not signed in, and keeps only a short one
 * to go to after the sign-in. See docs/rationale-app.md § "Signing in".
 */
final class StartSession extends FrameworkStartSession
{
    /** Longer than any address this app makes itself. */
    public const int LONGEST_ADDRESS = 500;

    private const string AFTER_SIGN_IN = 'url.intended';

    /** @param Session $session */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        if ($request->user() !== null) {
            parent::storeCurrentUrl($request, $session);

            return;
        }

        $wanted = $session->get(self::AFTER_SIGN_IN);

        if (is_string($wanted) && strlen($wanted) > self::LONGEST_ADDRESS) {
            $session->forget(self::AFTER_SIGN_IN);
        }
    }
}
