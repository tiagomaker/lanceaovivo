<?php

namespace App\Feeds;

use App\Enums\GameStatus;
use App\Feeds\Data\EventData;
use App\Feeds\Data\MatchSnapshot;
use App\Jobs\SendGoalNotification;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameFeed;
use App\Models\Player;
use App\Models\Team;
use App\Support\EventNarration;
use App\Support\LineupBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pulls one feed and writes what changed into the match. Safe to run again
 * and again: lances are matched by their source id, the narrator's own
 * lances are never touched, and imported lances they edited or deleted stay
 * the way they left them.
 */
class FeedSynchronizer
{
    /** Shown to the narrator when something other than the source fails; the details go to the log. */
    public const UNEXPECTED = 'Não foi possível gravar a atualização desta partida agora. O erro foi registrado e a próxima atualização tenta de novo.';

    /** @var list<int> goals created by the current sync */
    private array $newGoals = [];

    public function __construct(
        private readonly FeedManager $feeds,
        private readonly TeamResolver $resolver,
    ) {}

    /**
     * @return array{created: int, updated: int, deleted: int, changed: bool}
     *
     * @throws FeedException
     */
    public function sync(GameFeed $feed, ?MatchSnapshot $snapshot = null): array
    {
        // The queue, the narrator's "Atualizar" and an import never update the same match at once.
        $lock = Cache::lock("feeds:sync:{$feed->id}", 120);
        if (! $lock->get()) {
            throw new FeedException('Essa partida já está sendo atualizada agora. Tente de novo em alguns segundos.');
        }

        try {
            return $this->syncNow($feed, $snapshot);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{created: int, updated: int, deleted: int, changed: bool}
     *
     * @throws FeedException
     */
    private function syncNow(GameFeed $feed, ?MatchSnapshot $snapshot): array
    {
        $game = $feed->game()->with('homeTeam', 'awayTeam')->firstOrFail();
        $wasFinished = $game->status === GameStatus::Finished;

        try {
            $snapshot ??= $this->feeds->provider($feed->provider)->fetch($feed->external_id, $feed->league, $feed->source_url);
            $result = DB::transaction(fn () => $this->apply($feed, $game, $snapshot));
        } catch (Throwable $e) {
            $this->failed($feed, $e);

            throw $e instanceof FeedException ? $e : new FeedException(self::UNEXPECTED, 0, $e);
        }

        if ($result['changed']) {
            $game->broadcastChange();
        }

        // Goal alerts only for goals scored now, never for the backlog of a match imported late.
        if (! $wasFinished && $game->refresh()->status->isLive()) {
            foreach ($this->newGoals as $eventId) {
                SendGoalNotification::dispatch($eventId);
            }
        }

        $finished = $snapshot->status === GameStatus::Finished;
        $feed->forceFill([
            'league' => $feed->league ?? $snapshot->league,
            'last_synced_at' => now(),
            'last_error' => null,
            'failures' => 0,
            'next_sync_at' => $this->nextSync($feed, $game->refresh(), $snapshot),
            // One more pass after the final whistle picks up the final stats, then the feed rests.
            'enabled' => $feed->enabled && ! ($finished && $wasFinished),
        ])->save();

        return $result;
    }

    /** @return array{created: int, updated: int, deleted: int, changed: bool} */
    private function apply(GameFeed $feed, Game $game, MatchSnapshot $snapshot): array
    {
        $result = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'changed' => false];
        $teams = ['home' => $game->homeTeam, 'away' => $game->awayTeam];
        $this->resolver->inChannel($game->channel_id);

        foreach ($teams as $side => $team) {
            $data = $snapshot->{$side};
            if ($team->external_id === null && ! Team::query()->inChannel($game->channel_id)->where('external_id', $data->externalId)->exists()) {
                $team->forceFill(['external_id' => $data->externalId])->save();
            }
            $this->resolver->syncSquad($team, $data->players);
        }

        if ($feed->wants('details')) {
            $details = array_filter([
                'venue' => $snapshot->venue ? mb_substr($snapshot->venue, 0, 80) : null,
                'referee' => $snapshot->referee ? mb_substr($snapshot->referee, 0, 80) : null,
            ]);
            $game->fill($details);
        }

        if ($feed->wants('lineups')) {
            $result['changed'] = $this->syncLineupsSafely($feed, $game, $snapshot, $teams);
        }

        $eventsChanged = false;
        if ($feed->wants('events') || $feed->wants('narration')) {
            $counts = $this->syncEvents($feed, $game, $snapshot, $teams);
            $result = [...$result, ...$counts];
            $eventsChanged = array_sum($counts) > 0;
        }

        if ($feed->wants('score')) {
            $this->syncClock($game, $snapshot);
        }

        if ($feed->wants('stats') && $snapshot->stats) {
            $current = $game->statsWithDefaults();
            $merged = [
                'home' => array_merge($current['home'], $snapshot->stats['home']),
                'away' => array_merge($current['away'], $snapshot->stats['away']),
            ];
            if ($merged !== $current) {
                $game->stats = $merged;
            }
        }

        $dirty = $game->isDirty();
        $game->save();

        if ($eventsChanged) {
            $game->recalculateScore();
        }

        // The source's score wins: it already accounts for goals ruled out by VAR.
        if ($feed->wants('score') && $snapshot->homeScore !== null && $snapshot->awayScore !== null
            && ($game->home_score !== $snapshot->homeScore || $game->away_score !== $snapshot->awayScore)) {
            $game->forceFill(['home_score' => $snapshot->homeScore, 'away_score' => $snapshot->awayScore])->save();
            $dirty = true;
        }

        $result['changed'] = $result['changed'] || $dirty || $eventsChanged;

        return $result;
    }

    /** @param  array{home: Team, away: Team}  $teams */
    private function syncLineups(GameFeed $feed, Game $game, MatchSnapshot $snapshot, array $teams): bool
    {
        $plan = [];
        foreach ($teams as $side => $team) {
            $lineup = $snapshot->lineups[$side] ?? null;
            if (! $lineup) {
                continue;
            }

            $byExternal = collect($snapshot->{$side}->players)->keyBy('externalId');
            // Two source entries can land on the same player (a repeated name, a
            // player listed twice): each player counts once, starters first.
            $ids = fn (array $externalIds) => array_values(array_unique(array_filter(array_map(
                fn (string $ext) => $byExternal->has($ext) ? $this->resolver->player($team, $byExternal[$ext])->id : null,
                $externalIds,
            ))));

            $starters = $ids($lineup->starters);
            if (count($starters) !== 11) {
                continue;
            }

            $plan[$side] = [
                'team' => $team,
                'starters' => $starters,
                'bench' => array_slice(array_values(array_diff($ids($lineup->bench), $starters)), 0, 15),
                'formation' => $lineup->formation && LineupBuilder::isValidFormation($lineup->formation)
                    ? $lineup->formation
                    : $this->guessFormation($starters),
            ];
        }

        if (! $plan) {
            return false;
        }

        $hash = md5((string) json_encode(array_map(fn (array $p) => [$p['team']->id, $p['starters'], $p['bench'], $p['formation']], $plan)));
        if ($hash === $feed->lineup_hash) {
            return false;
        }

        foreach ($plan as $side => $p) {
            LineupBuilder::save($game, $p['team']->id, $p['starters'], $p['bench']);
            if ($p['formation']) {
                $game->{$side.'_formation'} = $p['formation'];
            }
        }

        $feed->lineup_hash = $hash;
        $feed->save();

        return true;
    }

    /**
     * Some sources list the eleven without a formation: count defenders,
     * midfielders and forwards instead, e.g. 4 + 4 + 2 = "4-4-2".
     *
     * @param  list<int>  $starters
     */
    private function guessFormation(array $starters): ?string
    {
        $counts = ['DF' => 0, 'MF' => 0, 'FW' => 0];
        foreach (Player::query()->whereIn('id', $starters)->get(['position']) as $player) {
            if (isset($counts[$player->position->value])) {
                $counts[$player->position->value]++;
            }
        }

        $formation = implode('-', $counts);

        return min($counts) > 0 && LineupBuilder::isValidFormation($formation) ? $formation : null;
    }

    /**
     * @param  array{home: Team, away: Team}  $teams
     * @return array{created: int, updated: int, deleted: int}
     */
    private function syncEvents(GameFeed $feed, Game $game, MatchSnapshot $snapshot, array $teams): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0];
        $this->newGoals = [];

        /** @var Collection<string, GameEvent> $existing */
        $existing = $game->events()->where('source', $feed->provider)->get()->keyBy('external_id');
        $seenKeys = [];

        foreach ($snapshot->events as $event) {
            if ($event->key) {
                $seenKeys[] = $event->externalId;
            }

            $wanted = $event->key ? $feed->wants('events') : $feed->wants('narration');
            if (! $wanted || $feed->isDismissed($event->externalId)) {
                continue;
            }

            $attributes = $this->eventAttributes($event, $teams);
            $row = $existing->get($event->externalId);

            if (! $row) {
                $created = $game->events()->create([...$attributes, 'source' => $feed->provider, 'external_id' => $event->externalId]);
                $counts['created']++;
                if ($created->type->isGoal()) {
                    $this->newGoals[] = $created->id;
                }

                continue;
            }

            if ($row->locked) {
                continue;
            }

            $row->fill($attributes);
            if ($row->isDirty()) {
                $row->save();
                $counts['updated']++;
            }
        }

        // A main lance that vanished from the source was cancelled (a goal ruled out, a card withdrawn).
        if ($seenKeys && $feed->wants('events')) {
            foreach ($existing as $externalId => $row) {
                if (str_starts_with((string) $externalId, 'k') && ! $row->locked && ! in_array($externalId, $seenKeys, true)) {
                    $row->delete();
                    $counts['deleted']++;
                }
            }
        }

        return $counts;
    }

    /**
     * @param  array{home: Team, away: Team}  $teams
     * @return array<string, mixed>
     */
    private function eventAttributes(EventData $event, array $teams): array
    {
        $team = $event->side ? $teams[$event->side] : null;
        $player = $team && $event->player ? $this->resolver->player($team, $event->player) : null;
        $related = $team && $player && $event->relatedPlayer ? $this->resolver->player($team, $event->relatedPlayer) : null;

        return [
            'type' => $event->type,
            'team_id' => $team?->id,
            'player_id' => $player?->id,
            'related_player_id' => $related && $related->id !== $player->id ? $related->id : null,
            'period' => $event->period,
            'minute' => max(0, min(130, $event->minute)),
            'extra_minute' => $event->extraMinute ? max(1, min(30, $event->extraMinute)) : null,
            'text' => $event->text ?? EventNarration::make($event->type, $team?->name, $player?->name, $related?->name),
        ];
    }

    /** Status and the running clock follow the source; small drifts are ignored so the clock doesn't jump. */
    private function syncClock(Game $game, MatchSnapshot $snapshot): void
    {
        if ($game->status === GameStatus::Scheduled && $snapshot->kickoffAt && ! $snapshot->kickoffAt->equalTo($game->kickoff_at)) {
            $game->kickoff_at = $snapshot->kickoffAt;
        }

        $to = $snapshot->status;
        if (! $to) {
            return;
        }

        if ($to !== $game->status) {
            $game->status = $to;
            $game->period_started_at = $to->isRunning() ? ($snapshot->periodStartedAt ?? $this->startFromMinute($to, $snapshot->minute)) : null;

            return;
        }

        if (! $to->isRunning()) {
            return;
        }

        if ($snapshot->periodStartedAt) {
            if (! $game->period_started_at || abs($game->period_started_at->diffInSeconds($snapshot->periodStartedAt)) > 30) {
                $game->period_started_at = $snapshot->periodStartedAt;
            }

            return;
        }

        if ($snapshot->minute !== null) {
            [$minute, $extra] = $game->currentMinute();
            if (abs(($minute + ($extra ?? 0)) - $snapshot->minute) >= 2) {
                $game->period_started_at = $this->startFromMinute($to, $snapshot->minute);
            }
        }
    }

    private function startFromMinute(GameStatus $status, ?int $minute): CarbonImmutable
    {
        if ($minute === null) {
            return now();
        }

        $base = $status->baseMinute();

        return now()->subSeconds(max(0, $minute - $base - 1) * 60);
    }

    /**
     * Lineups in their own savepoint: if they can't be saved, the score,
     * events and stats of this update still are.
     *
     * @param  array{home: Team, away: Team}  $teams
     */
    private function syncLineupsSafely(GameFeed $feed, Game $game, MatchSnapshot $snapshot, array $teams): bool
    {
        try {
            return DB::transaction(fn () => $this->syncLineups($feed, $game, $snapshot, $teams));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function nextSync(GameFeed $feed, Game $game, MatchSnapshot $snapshot): CarbonImmutable
    {
        // A few seconds early, so a feed on a 60-second interval is due on every scheduler tick.
        $interval = now()->addSeconds(max(30, $feed->interval_seconds - 5));
        $status = $snapshot->status ?? $game->status;

        if ($status === GameStatus::Finished) {
            return now()->addMinutes(10);
        }

        if ($status === GameStatus::Scheduled) {
            $until = now()->diffInMinutes($game->kickoff_at, false);

            return match (true) {
                $until > 180 => now()->addMinutes(30),
                $until > 60 => now()->addMinutes(10),
                default => $interval,
            };
        }

        return $interval;
    }

    private function failed(GameFeed $feed, Throwable $e): void
    {
        $failures = $feed->failures + 1;
        $backoff = min(900, $feed->interval_seconds * (2 ** min($failures - 1, 4)));

        $feed->forceFill([
            'failures' => $failures,
            'last_error' => mb_substr($e instanceof FeedException ? $e->getMessage() : self::UNEXPECTED, 0, 500),
            'next_sync_at' => now()->addSeconds($backoff),
            'enabled' => $feed->enabled && $failures < (int) config('feeds.max_failures', 10),
        ])->save();

        if (! $e instanceof FeedException) {
            report($e);
        }
    }
}
