<?php

namespace App\Feeds;

use App\Models\GameFeed;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The matches waiting for their next update, worked through one at a time.
 *
 * Shared hosting may run cron only every 15 to 30 minutes, so besides the
 * scheduler, the site's own traffic gives the queue a turn (RunDueWork).
 * Only one worker runs at a time, and each turn stops after a few matches or
 * a few seconds, so a busy round never piles up requests on the server.
 */
class FeedQueue
{
    private const LOCK = 'feeds:queue';

    public function __construct(private readonly FeedSynchronizer $synchronizer) {}

    /** @return Builder<GameFeed> */
    public static function due(): Builder
    {
        return GameFeed::query()
            ->where('enabled', true)
            // A suspended channel's matches stop following their source.
            ->whereDoesntHave('game.channel', fn ($q) => $q->whereNotNull('suspended_at'))
            ->where(fn ($q) => $q->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now()))
            ->orderByRaw('next_sync_at is not null')
            ->orderBy('next_sync_at');
    }

    /**
     * Updates due matches, oldest first, until none is due, $max were done or
     * $seconds have passed. Returns how many were tried, or null when another
     * worker already has the queue.
     *
     * @param  Closure(GameFeed, array{created: int, updated: int, deleted: int, changed: bool}|null, FeedException|null): void|null  $report
     */
    public function work(int $max, int $seconds, ?Closure $report = null): ?int
    {
        $lock = Cache::lock(self::LOCK, $seconds + 120);
        if (! $lock->get()) {
            return null;
        }

        $started = microtime(true);
        $tried = [];

        try {
            while (count($tried) < $max && microtime(true) - $started < $seconds) {
                $feed = self::due()->with('game')->whereNotIn('id', $tried ?: [0])->first();
                if (! $feed) {
                    break;
                }
                $tried[] = $feed->id;

                try {
                    $result = $this->synchronizer->sync($feed);
                    $report?->__invoke($feed, $result, null);
                } catch (FeedException $e) {
                    $report?->__invoke($feed, null, $e);
                } catch (Throwable $e) {
                    // A match that can't be updated never stops the others.
                    report($e);
                    $report?->__invoke($feed, null, new FeedException(FeedSynchronizer::UNEXPECTED, 0, $e));
                }
            }
        } finally {
            $lock->release();
        }

        return count($tried);
    }
}
