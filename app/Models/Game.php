<?php

namespace App\Models;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Events\GameSummaryUpdated;
use App\Events\GameUpdated;
use App\Models\Concerns\BelongsToChannel;
use App\Models\Concerns\InChannel;
use App\Support\Hosted;
use App\Support\LiveCache;
use Carbon\CarbonImmutable;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Throwable;

/**
 * @property int $id
 * @property int|null $channel_id
 * @property-read Channel|null $channel
 * @property int $home_team_id
 * @property int $away_team_id
 * @property string $competition
 * @property string|null $round
 * @property string|null $venue
 * @property string|null $referee
 * @property CarbonImmutable $kickoff_at
 * @property GameStatus $status
 * @property CarbonImmutable|null $period_started_at
 * @property int $home_score
 * @property int $away_score
 * @property string $home_formation
 * @property string $away_formation
 * @property array{home?: array<string, int>, away?: array<string, int>}|null $stats
 * @property bool $show_stats
 * @property bool $interactions_enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Game extends Model implements BelongsToChannel
{
    /** @use HasFactory<GameFactory> */
    use HasFactory, InChannel;

    public const STAT_KEYS = ['possession', 'shots', 'shots_on_target', 'corners', 'fouls', 'offsides'];

    protected $fillable = [
        'home_team_id', 'away_team_id', 'competition', 'round', 'venue', 'referee',
        'kickoff_at', 'status', 'period_started_at', 'home_score', 'away_score',
        'home_formation', 'away_formation', 'stats', 'show_stats', 'interactions_enabled',
    ];

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'datetime',
            'period_started_at' => 'datetime',
            'status' => GameStatus::class,
            'home_score' => 'integer',
            'away_score' => 'integer',
            'stats' => 'array',
            'show_stats' => 'boolean',
            'interactions_enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Team, $this> */
    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    /** @return HasMany<GameLineup, $this> */
    public function lineups(): HasMany
    {
        return $this->hasMany(GameLineup::class)->orderBy('sort');
    }

    /** @return HasMany<GameEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(GameEvent::class);
    }

    /** @return BelongsToMany<PushSubscription, $this> */
    public function pushSubscriptions(): BelongsToMany
    {
        return $this->belongsToMany(PushSubscription::class)->withTimestamps();
    }

    /** @return HasOne<GameFeed, $this> */
    public function feed(): HasOne
    {
        return $this->hasOne(GameFeed::class);
    }

    /** @return array{home: array<string, int>, away: array<string, int>} */
    public static function defaultStats(): array
    {
        $side = array_fill_keys(self::STAT_KEYS, 0);

        return [
            'home' => [...$side, 'possession' => 50],
            'away' => [...$side, 'possession' => 50],
        ];
    }

    /** @return array{home: array<string, int>, away: array<string, int>} */
    public function statsWithDefaults(): array
    {
        $defaults = self::defaultStats();
        $stats = $this->stats ?? [];

        return [
            'home' => array_merge($defaults['home'], $stats['home'] ?? []),
            'away' => array_merge($defaults['away'], $stats['away'] ?? []),
        ];
    }

    /**
     * The match minute right now, as [minute, stoppage-time minute].
     *
     * @return array{0: int, 1: int|null}
     */
    public function currentMinute(): array
    {
        if (! $this->status->isRunning() || ! $this->period_started_at) {
            return match ($this->status) {
                GameStatus::HalfTime => [45, null],
                GameStatus::Finished => [90, null],
                default => [0, null],
            };
        }

        $base = $this->status->baseMinute();
        $minute = $base + intdiv((int) $this->period_started_at->diffInSeconds(now()), 60) + 1;
        $limit = $base + 45;

        return $minute > $limit ? [$limit, $minute - $limit] : [$minute, null];
    }

    public function recalculateScore(): void
    {
        $home = 0;
        $away = 0;

        foreach ($this->events()->get(['type', 'team_id']) as $event) {
            if (! $event->type->isGoal() || ! $event->team_id) {
                continue;
            }

            $forHome = $event->team_id === $this->home_team_id;
            if ($event->type === EventType::OwnGoal) {
                $forHome = ! $forHome;
            }

            $forHome ? $home++ : $away++;
        }

        $this->forceFill(['home_score' => $home, 'away_score' => $away])->save();
    }

    /** Push the current state of the match to everyone watching. */
    public function broadcastChange(): void
    {
        LiveCache::forget($this);

        try {
            $game = $this->fresh();
            GameUpdated::dispatch($game);
            GameSummaryUpdated::dispatch($game);
        } catch (Throwable $e) {
            // A WebSocket server outage must never block the narrator from saving.
            report($e);
        }
    }

    /** "gremio-x-mirassol-campeonato-brasileiro": the readable part of the public address. */
    public function slug(): string
    {
        $this->loadMissing('homeTeam', 'awayTeam');

        $slug = Str::of("{$this->homeTeam->name} x {$this->awayTeam->name} {$this->competition}")
            ->slug('-', 'pt')
            ->limit(120, '')
            ->rtrim('-')
            ->toString();

        return $slug !== '' ? $slug : 'jogo';
    }

    /**
     * The public match page: /5/gremio-x-mirassol-campeonato-brasileiro on the
     * main site, meu.lanceaovivo.com.br/canal/5/... for a channel's game.
     */
    public function publicUrl(bool $absolute = true): string
    {
        if ($this->channel_id !== null) {
            return route('channels.games.show', [
                'channel' => $this->channel->slug,
                'game' => $this->id,
                'slug' => $this->slug(),
            ], $absolute);
        }

        $parameters = ['game' => $this->id, 'slug' => $this->slug()];

        // Main-site games live on the main domain, even when asked from the hosted one.
        if ($absolute && Hosted::is(request())) {
            return rtrim((string) config('app.url'), '/').route('games.show', $parameters, false);
        }

        return route('games.show', $parameters, $absolute);
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        $this->loadMissing('homeTeam', 'awayTeam');

        return [
            'id' => $this->id,
            'slug' => $this->slug(),
            // Path only: the page that lists the game is on the game's own domain.
            'url' => $this->publicUrl(false),
            'competition' => $this->competition,
            'round' => $this->round,
            'venue' => $this->venue,
            'kickoff_at' => $this->kickoff_at->toIso8601String(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_live' => $this->status->isLive(),
            'period_started_at' => $this->period_started_at?->toIso8601String(),
            'home_score' => $this->home_score,
            'away_score' => $this->away_score,
            'home_team' => $this->homeTeam->toSummary(),
            'away_team' => $this->awayTeam->toSummary(),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        $this->loadMissing('lineups.player', 'events.player', 'events.relatedPlayer');

        $lineup = function (int $teamId): array {
            $rows = $this->lineups->where('team_id', $teamId);
            $map = fn (GameLineup $row) => [
                ...$row->player->toSummary(),
                'is_captain' => $row->is_captain,
            ];

            return [
                'starters' => $rows->where('is_starter', true)->map($map)->values()->all(),
                'bench' => $rows->where('is_starter', false)->map($map)->values()->all(),
            ];
        };

        $periodRank = fn (?GameStatus $period) => match ($period) {
            GameStatus::Scheduled, null => 0,
            GameStatus::FirstHalf => 1,
            GameStatus::HalfTime => 2,
            GameStatus::SecondHalf => 3,
            GameStatus::Finished => 4,
        };

        $events = $this->events
            ->sortByDesc(fn (GameEvent $e) => sprintf(
                '%d-%03d-%03d-%010d',
                $periodRank($e->period),
                $e->minute,
                $e->extra_minute ?? 0,
                $e->id,
            ))
            ->map(fn (GameEvent $e) => $e->toPayload())
            ->values()
            ->all();

        return [
            ...$this->toSummary(),
            'referee' => $this->referee,
            'home_formation' => $this->home_formation,
            'away_formation' => $this->away_formation,
            'stats' => $this->statsWithDefaults(),
            'show_stats' => $this->show_stats ?? true,
            'interactions_enabled' => $this->interactions_enabled ?? true,
            'lineups' => [
                'home' => $lineup($this->home_team_id),
                'away' => $lineup($this->away_team_id),
            ],
            'events' => $events,
        ];
    }
}
