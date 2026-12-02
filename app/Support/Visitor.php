<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Anonymous id for someone watching the public site, kept in a long-lived
 * cookie. Votes and reactions store only an HMAC of it.
 */
class Visitor
{
    public const COOKIE = 'lav_visitor';

    public static function id(Request $request): string
    {
        $id = $request->cookie(self::COOKIE);

        if (! is_string($id) || ! preg_match('/^[a-f0-9]{32}$/', $id)) {
            $id = bin2hex(random_bytes(16));
            Cookie::queue(Cookie::forever(self::COOKIE, $id, sameSite: 'lax'));
            $request->cookies->set(self::COOKIE, $id);
        }

        return hash_hmac('sha256', $id, (string) config('app.key'));
    }
}
