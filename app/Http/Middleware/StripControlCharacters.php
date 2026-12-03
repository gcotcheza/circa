<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Support\Str;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * C0 control characters, out of every box but a password's, before anything
 * reads one: a NUL mid-name was stored truncated, "Chicken\x00 curry" as "Chicken".
 * Tab, newline and carriage return stay, since a note's line breaks are the user's.
 * First in the global stack, so TrimStrings and ConvertEmptyStringsToNull then
 * trim what the strip exposed and null a box that held nothing else.
 */
final class StripControlCharacters extends TransformsRequest
{
    /**
     * `\t`, `\n` and `\r` cut out of the C0 range; matched byte-wise on
     * purpose, since no continuation byte of a UTF-8 sequence can land here
     * and the `u` flag would refuse the malformed input this is here to clean.
     */
    private const CONTROL_CHARACTERS = '/[\x00-\x08\x0B\x0C\x0E-\x1F]/';

    /** @var list<string> */
    private const EXCEPT = ['current_password', 'password', 'password_confirmation'];

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    protected function transform($key, $value)
    {
        if (! is_string($value) || Str::is(self::EXCEPT, $key)) {
            return $value;
        }

        $stripped = preg_replace(self::CONTROL_CHARACTERS, '', $value);

        // Null is a PCRE failure a bare character class cannot produce; keep
        // the value rather than blank a box on an impossibility.
        return is_string($stripped) ? $stripped : $value;
    }
}
