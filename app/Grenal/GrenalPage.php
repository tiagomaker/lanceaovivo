<?php

namespace App\Grenal;

use App\Enums\EventType;
use App\Feeds\Standings;
use App\Models\Game;
use App\Models\GameEvent;
use Illuminate\Support\Str;

/**
 * Everything on /grenal that comes from the site itself: the last match of
 * each club, with the goals, and the bottom of the league table.
 */
class GrenalPage
{
    public function __construct(private readonly Standings $standings) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        return [
            'matches' => [
                'gremio' => $this->lastMatch('gremio'),
                'inter' => $this->lastMatch('inter'),
            ],
            'table' => $this->table(),
        ];
    }

    /**
     * Last match of the club on the main site (finished or being played), with its goals.
     *
     * @return array<string, mixed>|null
     */
    private function lastMatch(string $club): ?array
    {
        $names = config("grenal.clubs.{$club}.names");

        $game = Game::query()
            ->inChannel(null)
            ->where('kickoff_at', '<=', now()->addHours(3))
            ->where(fn ($q) => $q->whereHas('homeTeam', fn ($t) => $t->whereIn('name', $names))
                ->orWhereHas('awayTeam', fn ($t) => $t->whereIn('name', $names)))
            ->with('homeTeam', 'awayTeam', 'events.player')
            ->latest('kickoff_at')
            ->first();

        if (! $game) {
            return null;
        }

        $goals = $game->events
            ->filter(fn (GameEvent $e) => $e->type->isGoal())
            ->sortBy(fn (GameEvent $e) => [$e->minute ?? 0, $e->id])
            ->map(fn (GameEvent $e) => [
                'minute' => $e->minute,
                'extra' => $e->extra_minute,
                'player' => $e->player?->name,
                'own_goal' => $e->type === EventType::OwnGoal,
                'penalty' => $e->type === EventType::PenaltyGoal,
                // An own goal counts for the other side.
                'side' => ($e->team_id === $game->home_team_id) !== ($e->type === EventType::OwnGoal) ? 'home' : 'away',
            ])
            ->values()
            ->all();

        return [
            ...$game->toSummary(),
            'club_side' => in_array($game->homeTeam->name, $names, true) ? 'home' : 'away',
            'goals' => $goals,
        ];
    }

    /**
     * The bottom half of the Série A table, with both clubs marked.
     *
     * @return array{season: mixed, rows: array<int, array<string, mixed>>}|null
     */
    private function table(): ?array
    {
        $table = rescue(fn () => $this->standings->table('bra.1'), null);
        $rows = $table['groups'][0]['rows'] ?? null;
        if (! $rows) {
            return null;
        }

        $club = function (string $name): ?string {
            foreach (['gremio', 'inter'] as $key) {
                foreach (config("grenal.clubs.{$key}.names") as $alias) {
                    if (Str::lower(Str::ascii($alias)) === Str::lower(Str::ascii($name))) {
                        return $key;
                    }
                }
            }

            return null;
        };

        return [
            'season' => $table['season'] ?? null,
            'rows' => array_values(array_map(fn (array $row) => [
                'rank' => $row['rank'],
                'name' => $row['name'],
                'short_name' => $row['short_name'],
                'logo' => $row['logo'],
                'played' => $row['played'],
                'wins' => $row['wins'],
                'goal_diff' => $row['goals_for'] - $row['goals_against'],
                'points' => $row['points'],
                'zone' => $row['zone'],
                'club' => $club($row['name']),
            ], array_filter($rows, fn (array $row) => $row['rank'] >= 13))),
        ];
    }
}
