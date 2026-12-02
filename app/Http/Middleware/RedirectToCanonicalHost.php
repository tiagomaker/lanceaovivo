<?php

namespace App\Http\Middleware;

use App\Support\Hosted;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In production the site answers on two addresses only: APP_URL (the main
 * site) and the channels domain. Any other name pointing at the same server
 * (an old address, www) moves to APP_URL, and plain HTTP moves to HTTPS when
 * APP_URL uses it. Old links keep working, and logins and cookies always land
 * on one host.
 */
class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction()) {
            return $next($request);
        }

        $root = rtrim((string) config('app.url'), '/');
        $main = (string) parse_url($root, PHP_URL_HOST);
        $https = parse_url($root, PHP_URL_SCHEME) === 'https';
        $host = $request->getHost();

        if ($main === '') {
            return $next($request);
        }

        $known = $host === $main || Hosted::is($request);
        if ($known && ($request->isSecure() || ! $https)) {
            return $next($request);
        }

        // A known host only gets here over plain HTTP on an HTTPS site.
        $base = $known ? "https://{$host}" : $root;
        $query = $request->getQueryString();
        $target = $base.$request->getPathInfo().($query !== null ? "?{$query}" : '');

        // A form sent to an old address keeps its method and body.
        return redirect()->away($target, $request->isMethodSafe() ? 301 : 308);
    }
}
