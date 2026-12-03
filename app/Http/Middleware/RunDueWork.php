<?php

namespace App\Http\Middleware;

use App\Analytics\Recorder;
use App\Feeds\FeedQueue;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Background work driven by the site's own traffic, for hosts whose cron
 * runs only every 15 to 30 minutes: at most every few seconds, after a
 * response has gone out, one request gives the match queue a short turn
 * and counts who is online. The visitor never waits for it.
 */
class RunDueWork
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $config = config('lanceaovivo.background_work');
        if (! ($config['enabled'] ?? false)) {
            return;
        }

        if (config('feeds.enabled') && Cache::add('work:feeds-turn', true, (int) $config['every_seconds'])) {
            @set_time_limit((int) $config['seconds'] + 30);
            rescue(fn () => app(FeedQueue::class)->work((int) $config['max'], (int) $config['seconds']));
        }

        if (config('lanceaovivo.analytics') && Cache::add('work:analytics-online', true, 55)) {
            rescue(fn () => app(Recorder::class)->snapshotOnline(), report: false);
        }

        if (config('lanceaovivo.analytics') && Cache::add('work:analytics-prune', true, 86400)) {
            rescue(fn () => app(Recorder::class)->prune(), report: false);
        }
    }
}
