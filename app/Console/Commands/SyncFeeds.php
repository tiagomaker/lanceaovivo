<?php

namespace App\Console\Commands;

use App\Feeds\FeedException;
use App\Feeds\FeedQueue;
use App\Feeds\FeedSynchronizer;
use App\Models\GameFeed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:sync {--game= : Sync only this match, due or not} {--all : Sync every active feed now} {--max=200 : Most matches to update in this run} {--seconds=240 : Stop starting new updates after this many seconds}')]
#[Description('Pull score, lances, narration, lineups and stats from the online sources of active matches')]
class SyncFeeds extends Command
{
    public function handle(FeedSynchronizer $synchronizer, FeedQueue $queue): int
    {
        if (! config('feeds.enabled')) {
            $this->components->warn('Automatic feeds are switched off (FEEDS_ENABLED=false).');

            return self::SUCCESS;
        }

        $report = function (GameFeed $feed, ?array $result, ?FeedException $error): void {
            $label = "#{$feed->game_id} {$feed->provider}:{$feed->external_id}";

            if ($error) {
                $this->components->error("{$label}: {$error->getMessage()}");
            } elseif ($result) {
                $this->components->info(sprintf('%s: %d new, %d updated, %d removed', $label, $result['created'], $result['updated'], $result['deleted']));
            }
        };

        if ($this->option('game') || $this->option('all')) {
            $feeds = GameFeed::query()
                ->when($this->option('game'), fn ($q, $game) => $q->where('game_id', $game))
                ->unless($this->option('game'), fn ($q) => $q->where('enabled', true))
                ->whereDoesntHave('game.channel', fn ($q) => $q->whereNotNull('suspended_at'))
                ->get();

            foreach ($feeds as $feed) {
                try {
                    $report($feed, $synchronizer->sync($feed), null);
                } catch (FeedException $e) {
                    $report($feed, null, $e);
                }
            }

            return self::SUCCESS;
        }

        // The due matches, one at a time; the site's traffic may already be on it.
        if ($queue->work((int) $this->option('max'), (int) $this->option('seconds'), $report) === null) {
            $this->components->info('Another worker is already updating the matches.');
        }

        return self::SUCCESS;
    }
}
