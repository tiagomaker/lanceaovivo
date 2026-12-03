<?php

namespace App\Feeds;

use App\Feeds\Data\FeedReference;
use App\Feeds\Data\MatchListing;
use App\Models\AutoImport;
use App\Models\GameFeed;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Importação automática": finds the matches of the competitions the master
 * picked on ESPN's fixture lists and imports them into the main site with
 * automatic narration on, a few per turn, each match only once.
 */
class AutoImporter
{
    public const SETTINGS = 'auto_import';

    public const LAST_RUN = 'auto_import_last_run';

    public function __construct(
        private readonly FeedManager $feeds,
        private readonly GameImporter $importer,
    ) {}

    /** @return array{enabled: bool, leagues: array<int, string>, days: int} */
    public static function settings(): array
    {
        $saved = Settings::get(self::SETTINGS, []);
        $known = array_keys(self::competitions());

        return [
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'leagues' => array_values(array_intersect($saved['leagues'] ?? config('feeds.auto_import.defaults'), $known)),
            'days' => array_key_exists((int) ($saved['days'] ?? 1), config('feeds.auto_import.days')) ? (int) ($saved['days'] ?? 1) : 1,
        ];
    }

    /** @param  array{enabled: bool, leagues: array<int, string>, days: int}  $settings */
    public static function save(array $settings): void
    {
        Settings::put(self::SETTINGS, $settings);

        // The next page view starts a search with the new choices.
        Cache::forget('work:auto-import');
    }

    /** @return array<string, string> Every competition on offer, key => label. */
    public static function competitions(): array
    {
        $labels = config('feeds.leagues');
        $teams = config('feeds.auto_import.teams');
        $all = [];

        foreach (config('feeds.auto_import.groups') as $keys) {
            foreach ($keys as $key) {
                $all[$key] = $teams[$key]['label'] ?? $labels[$key] ?? $key;
            }
        }

        return $all;
    }

    /**
     * Looks for new matches and imports up to `$max` of them, stopping early
     * after `$seconds`. Null when another search is already running.
     *
     * @param  Closure(MatchListing, AutoImport): void|null  $report
     * @return array{found: int, imported: int, failed: int, pending: int, errors: array<string, string>}|null
     */
    public function run(int $max, int $seconds, ?Closure $report = null): ?array
    {
        $lock = Cache::lock('feeds:auto-import', max(120, $seconds + 90));
        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->runNow($max, $seconds, $report);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Closure(MatchListing, AutoImport): void|null  $report
     * @return array{found: int, imported: int, failed: int, pending: int, errors: array<string, string>}
     */
    private function runNow(int $max, int $seconds, ?Closure $report): array
    {
        $settings = self::settings();
        $result = ['found' => 0, 'imported' => 0, 'failed' => 0, 'pending' => 0, 'errors' => []];

        if (! $settings['enabled'] || ! $settings['leagues']) {
            return $result;
        }

        $started = microtime(true);
        $found = $this->discover($settings, $result['errors']);
        $pending = $this->pending($found);
        $result['found'] = count($found);

        foreach ($pending as $match) {
            if ($max <= $result['imported'] + $result['failed'] || microtime(true) - $started >= $seconds) {
                break;
            }

            $record = $this->import($match);
            $result[$record->status === AutoImport::IMPORTED ? 'imported' : 'failed']++;

            if ($report) {
                $report($match, $record);
            }
        }

        $result['pending'] = count($pending) - $result['imported'] - $result['failed'];

        Settings::put(self::LAST_RUN, [...$result, 'at' => now()->toIso8601String()]);

        return $result;
    }

    /**
     * The matches still to be played (or being played) in the chosen
     * competitions and days, soonest first.
     *
     * @param  array{enabled: bool, leagues: array<int, string>, days: int}  $settings
     * @param  array<string, string>  $errors
     * @return array<string, MatchListing>
     */
    private function discover(array $settings, array &$errors): array
    {
        $today = CarbonImmutable::now(config('lanceaovivo.timezone'))->startOfDay();
        $teams = config('feeds.auto_import.teams');
        $since = now()->subHours(3);
        $found = [];

        foreach ($settings['leagues'] as $key) {
            $team = $teams[$key] ?? null;

            foreach ($team['leagues'] ?? [$key] as $league) {
                for ($day = 0; $day <= $settings['days']; $day++) {
                    try {
                        $listings = $this->listings($league, $today->addDays($day));
                    } catch (FeedException $e) {
                        $errors[$key] = $e->getMessage();

                        continue;
                    }

                    foreach ($listings as $match) {
                        if ($team && ! in_array($team['team'], [$match->home['id'], $match->away['id']], true)) {
                            continue;
                        }
                        if ($match->state === 'post' || $match->kickoffAt->lessThan($since)) {
                            continue;
                        }

                        $found[$match->externalId] ??= $match;
                    }
                }
            }
        }

        uasort($found, fn (MatchListing $a, MatchListing $b) => $a->kickoffAt <=> $b->kickoffAt);

        return $found;
    }

    /**
     * @return array<int, MatchListing>
     *
     * @throws FeedException
     */
    private function listings(string $league, CarbonImmutable $day): array
    {
        // Kept as plain arrays: the cache refuses to restore objects.
        $rows = Cache::remember(
            "auto-import:listings:{$league}:{$day->format('Ymd')}",
            (int) config('feeds.auto_import.listing_ttl', 1200),
            fn () => array_map(fn (MatchListing $m) => $m->toArray(), $this->feeds->provider('espn')->matches($league, $day)),
        );

        return array_map(MatchListing::fromArray(...), $rows);
    }

    /**
     * Leaves out matches already on the main site and the ones tried before:
     * imported (even if deleted since), or failed too often or too recently.
     *
     * @param  array<string, MatchListing>  $found
     * @return array<int, MatchListing>
     */
    private function pending(array $found): array
    {
        if (! $found) {
            return [];
        }

        $ids = array_map('strval', array_keys($found));

        $onSite = GameFeed::query()
            ->whereHas('game', fn ($q) => $q->inChannel(null))
            ->where('provider', 'espn')
            ->whereIn('external_id', $ids)
            ->pluck('external_id')
            ->all();

        $tried = AutoImport::query()
            ->where('provider', 'espn')
            ->whereIn('external_id', $ids)
            ->get()
            ->filter(fn (AutoImport $r) => $r->status === AutoImport::IMPORTED
                || $r->attempts >= (int) config('feeds.auto_import.attempts', 3)
                || $r->updated_at?->greaterThan(now()->subMinutes(10)))
            ->pluck('external_id')
            ->all();

        $skip = array_flip([...$onSite, ...$tried]);

        return array_values(array_filter($found, fn (MatchListing $m) => ! isset($skip[$m->externalId])));
    }

    private function import(MatchListing $match): AutoImport
    {
        $record = AutoImport::query()->firstOrNew(
            ['provider' => $match->provider, 'external_id' => $match->externalId],
            ['league' => $match->league, 'home' => mb_substr($match->home['name'], 0, 80), 'away' => mb_substr($match->away['name'], 0, 80)],
        );
        $record->kickoff_at = $match->kickoffAt;
        $record->attempts++;

        try {
            ['game' => $game, 'error' => $error] = $this->importer->import(new FeedReference($match->provider, $match->externalId, $match->league));
            $record->fill(['status' => AutoImport::IMPORTED, 'game_id' => $game->id, 'error' => $error ? mb_substr($error, 0, 500) : null]);
        } catch (Throwable $e) {
            if (! $e instanceof FeedException) {
                report($e);
            }
            $record->fill([
                'status' => AutoImport::FAILED,
                'error' => mb_substr($e instanceof FeedException ? $e->getMessage() : 'Erro inesperado ao importar. O erro foi registrado.', 0, 500),
            ]);
        }

        $record->save();

        return $record;
    }
}
