<?php

namespace App\Console\Commands;

use App\Feeds\FeedException;
use App\Feeds\FeedSynchronizer;
use App\Models\GameFeed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:sync {--game= : Sync only this match, due or not} {--all : Sync every active feed now}')]
#[Description('Pull score, lances, narration, lineups and stats from the online sources of active matches')]
class SyncFeeds extends Command
{
    public function handle(FeedSynchronizer $synchronizer): int
    {
        if (! config('feeds.enabled')) {
            $this->components->warn('Automatic feeds are switched off (FEEDS_ENABLED=false).');

            return self::SUCCESS;
        }

        $feeds = GameFeed::query()
            ->with('game')
            ->when($this->option('game'), fn ($q, $game) => $q->where('game_id', $game))
            ->unless($this->option('game'), fn ($q) => $q->where('enabled', true))
            // A suspended channel's matches stop following their source.
            ->whereDoesntHave('game.channel', fn ($q) => $q->whereNotNull('suspended_at'))
            ->unless($this->option('game') || $this->option('all'), fn ($q) => $q->where(
                fn ($q) => $q->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now()),
            ))
            ->orderBy('next_sync_at')
            ->get();

        foreach ($feeds as $feed) {
            $label = "#{$feed->game_id} {$feed->provider}:{$feed->external_id}";

            try {
                $result = $synchronizer->sync($feed);
                $this->components->info(sprintf(
                    '%s: %d new, %d updated, %d removed',
                    $label, $result['created'], $result['updated'], $result['deleted'],
                ));
            } catch (FeedException $e) {
                $this->components->error("{$label}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
