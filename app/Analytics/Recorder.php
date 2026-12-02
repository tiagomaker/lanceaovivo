<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes visits down, cheaply: a page opened costs a few small writes, and a
 * page refreshing its live data writes at most once a minute per visitor,
 * just to keep them counted as online.
 */
class Recorder
{
    /** A visitor seen within this many minutes is online. */
    public const ONLINE_MINUTES = 5;

    private const HEARTBEAT_SECONDS = 60;

    public function record(Visit $visit): void
    {
        $now = CarbonImmutable::now('UTC');
        $seen = DB::table('analytics_presence')->where('visitor', $visit->visitor)->first(['page', 'last_seen_at']);
        $lastSeen = $seen ? CarbonImmutable::parse((string) $seen->last_seen_at, 'UTC') : null;

        if (! $visit->opened) {
            // Background refresh of a page already counted.
            if ($lastSeen === null || $lastSeen->diffInSeconds($now) >= self::HEARTBEAT_SECONDS || $seen->page !== $visit->page) {
                $this->presence($visit, $now);
            }

            return;
        }

        DB::table('analytics_hourly')->upsert([[
            'hour' => $now->startOfHour()->format('Y-m-d H:i:s'),
            'page' => $visit->page,
            'game_id' => $visit->gameId,
            'channel_id' => $visit->channelId,
            'views' => 1,
        ]], ['hour', 'page'], ['views' => DB::raw('views + 1')]);

        $today = $now->setTimezone((string) config('lanceaovivo.timezone'))->format('Y-m-d');
        $firstToday = $lastSeen === null || $lastSeen->setTimezone((string) config('lanceaovivo.timezone'))->format('Y-m-d') !== $today;

        if ($firstToday) {
            DB::table('analytics_visitors')->insertOrIgnore([
                'day' => $today,
                'visitor' => $visit->visitor,
                'source' => $visit->source,
                'device' => $visit->device,
                'first_page' => $visit->page,
            ]);
        }

        if ($firstToday || $seen->page !== $visit->page) {
            DB::table('analytics_page_visitors')->insertOrIgnore([
                'page' => $visit->page,
                'visitor' => $visit->visitor,
                'day' => $today,
            ]);
        }

        $this->presence($visit, $now);
    }

    private function presence(Visit $visit, CarbonImmutable $now): void
    {
        DB::table('analytics_presence')->upsert([[
            'visitor' => $visit->visitor,
            'page' => $visit->page,
            'game_id' => $visit->gameId,
            'channel_id' => $visit->channelId,
            'last_seen_at' => $now->format('Y-m-d H:i:s'),
        ]], ['visitor'], ['page', 'game_id', 'channel_id', 'last_seen_at']);
    }

    /** The scheduler's per-minute count of who is online, for the peak and the chart. */
    public function snapshotOnline(): int
    {
        $now = CarbonImmutable::now('UTC');
        $online = DB::table('analytics_presence')
            ->where('last_seen_at', '>=', $now->subMinutes(self::ONLINE_MINUTES)->format('Y-m-d H:i:s'))
            ->count();

        DB::table('analytics_online')->upsert([[
            'minute' => $now->startOfMinute()->format('Y-m-d H:i:s'),
            'online' => $online,
        ]], ['minute'], ['online']);

        return $online;
    }

    /** Old detail goes; the hourly page views stay for good. */
    public function prune(): void
    {
        $now = CarbonImmutable::now('UTC');

        DB::table('analytics_presence')->where('last_seen_at', '<', $now->subDay()->format('Y-m-d H:i:s'))->delete();
        DB::table('analytics_online')->where('minute', '<', $now->subDays(30)->format('Y-m-d H:i:s'))->delete();
        DB::table('analytics_visitors')->where('day', '<', $now->subDays(400)->format('Y-m-d'))->delete();
        DB::table('analytics_page_visitors')->where('day', '<', $now->subDays(400)->format('Y-m-d'))->delete();
    }
}
