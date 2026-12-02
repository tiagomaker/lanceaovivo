<?php

namespace App\Http\Middleware;

use App\Models\Concerns\BelongsToChannel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel routes only reach records of the user's own channel (or, for main
 * site accounts, of the main site). Anything else answers as if it did not
 * exist. The main site's master reaches every channel's records.
 */
class EnsureChannelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->isSiteMaster()) {
            return $next($request);
        }

        $channelId = $user?->channel_id;

        foreach ($request->route()?->parameters() ?? [] as $value) {
            if ($value instanceof BelongsToChannel && $value->channelId() !== $channelId) {
                abort(404);
            }
        }

        return $next($request);
    }
}
