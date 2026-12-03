<?php

namespace App\Feeds;

use App\Enums\GameStatus;
use App\Feeds\Data\FeedReference;
use App\Models\Game;
use App\Models\GameFeed;
use App\Support\LineupBuilder;
use Illuminate\Support\Facades\DB;

/** Turns a match on an online source into a local game with a live feed attached. */
class GameImporter
{
    public function __construct(
        private readonly FeedManager $feeds,
        private readonly TeamResolver $resolver,
        private readonly FeedSynchronizer $synchronizer,
    ) {}

    /**
     * @return array{game: Game, created: bool, error: string|null}
     *
     * @throws FeedException
     */
    public function import(FeedReference $reference, ?int $channelId = null): array
    {
        // Each channel imports its own copy of a match; null is the main site.
        $existing = GameFeed::query()
            ->whereHas('game', fn ($q) => $q->inChannel($channelId))
            ->where('provider', $reference->provider)
            ->where('external_id', $reference->externalId)
            ->with('game')
            ->first();

        if ($existing?->game) {
            return ['game' => $existing->game, 'created' => false, 'error' => null];
        }

        $provider = $this->feeds->provider($reference->provider);
        $snapshot = $provider->fetch($reference->externalId, $reference->league, $reference->url);
        $league = $snapshot->league ?? $reference->league;

        $this->resolver->inChannel($channelId);

        // Before lineups are announced the match lists nobody, so bring in the
        // whole squad. Fetched before the transaction: the database is never
        // held while waiting on the source.
        $squads = [];
        foreach (['home', 'away'] as $side) {
            $data = $snapshot->{$side};
            $squads[$side] = $data->players ?: rescue(fn () => $provider->squad($data->externalId, $league), [], false);
        }

        [$game, $feed] = DB::transaction(function () use ($reference, $snapshot, $squads, $league, $channelId) {
            $home = $this->resolver->team($snapshot->home);
            $away = $this->resolver->team($snapshot->away);

            foreach (['home' => $home, 'away' => $away] as $side => $team) {
                $this->resolver->syncSquad($team, $squads[$side]);
            }

            $formations = config('lanceaovivo.formations');
            $formation = fn (string $side, string $fallback) => ($f = $snapshot->lineups[$side]?->formation) && LineupBuilder::isValidFormation($f) ? $f : $fallback;

            $game = new Game([
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'competition' => mb_substr($snapshot->competition ?? config('feeds.leagues', [])[$league] ?? 'Futebol', 0, 80),
                'round' => $snapshot->round ? mb_substr($snapshot->round, 0, 40) : null,
                'venue' => $snapshot->venue ? mb_substr($snapshot->venue, 0, 80) : null,
                'referee' => $snapshot->referee ? mb_substr($snapshot->referee, 0, 80) : null,
                'kickoff_at' => $snapshot->kickoffAt ?? now(),
                'status' => GameStatus::Scheduled,
                'home_formation' => $formation('home', $formations[0]),
                'away_formation' => $formation('away', $formations[1] ?? $formations[0]),
                'stats' => Game::defaultStats(),
            ]);
            $game->channel_id = $channelId;
            $game->save();

            foreach ([[$home, $game->home_formation], [$away, $game->away_formation]] as [$team, $f]) {
                $pick = LineupBuilder::suggest($team, $f);
                if ($pick['starters']) {
                    LineupBuilder::save($game, $team->id, $pick['starters'], $pick['bench']);
                }
            }

            $feed = $game->feed()->create([
                'provider' => $reference->provider,
                'external_id' => $reference->externalId,
                'league' => $league,
                'source_url' => $reference->url ?? $snapshot->publicUrl,
                'interval_seconds' => GameFeed::INTERVALS[0],
                'next_sync_at' => now(),
            ]);

            return [$game, $feed];
        });

        $error = null;
        try {
            $this->synchronizer->sync($feed, $snapshot);
        } catch (FeedException $e) {
            $error = $e->getMessage();
        }

        return ['game' => $game->refresh(), 'created' => true, 'error' => $error];
    }
}
