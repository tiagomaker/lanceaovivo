<?php

namespace App\Http\Middleware;

use App\Support\Hosted;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Main site accounts work on the main domain, channel accounts on the hosted
 * one, and a suspended channel signs its people out.
 */
class EnsureUserMatchesHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (($user->channel_id !== null) !== Hosted::is($request) || $user->channel?->isSuspended())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }

        return $next($request);
    }
}
