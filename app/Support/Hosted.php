<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The hosted domain (meu.lanceaovivo.com.br), where channels live. The main
 * site keeps its own domain and its own accounts: a login only works on the
 * domain its account belongs to.
 */
class Hosted
{
    public static function domain(): string
    {
        return (string) config('lanceaovivo.hosted_domain');
    }

    public static function is(Request $request): bool
    {
        return strtolower($request->getHost()) === strtolower(self::domain());
    }
}
