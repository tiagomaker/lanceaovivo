<?php

namespace App\Support;

use App\Enums\Position;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Support\Collection;

class LineupBuilder
{
    public const FORMATION_REGEX = '/^[1-6](-[1-6]){1,4}$/';

    /** @return list<int> outfield rows, e.g. "4-3-3" => [4, 3, 3] */
    public static function rows(string $formation): array
    {
        return array_map('intval', explode('-', $formation));
    }

    public static function isValidFormation(string $formation): bool
    {
        return preg_match(self::FORMATION_REGEX, $formation) === 1
            && array_sum(self::rows($formation)) === 10;
    }

    /**
     * Picks a sensible starting eleven for a formation: one keeper, the first
     * row from defenders, the last row from forwards, the middle from
     * midfielders, topping up from whoever is left when a position runs short.
     *
     * @return array{starters: list<int>, bench: list<int>}
     */
    public static function suggest(Team $team, string $formation): array
    {
        /** @var Collection<int, Player> $pool */
        $pool = $team->players()->get()->keyBy('id');
        $rows = self::rows($formation);
        $need = [
            Position::Goalkeeper->value => 1,
            Position::Defender->value => $rows[0],
            Position::Midfielder->value => array_sum(array_slice($rows, 1, -1)),
            Position::Forward->value => count($rows) > 1 ? $rows[count($rows) - 1] : 0,
        ];

        $starters = [];
        foreach ($need as $position => $count) {
            $picked = $pool->filter(fn (Player $p) => $p->position->value === $position)->take($count);
            foreach ($picked as $player) {
                $starters[] = $player->id;
                $pool->forget($player->id);
            }
        }

        while (count($starters) < 11 && $pool->isNotEmpty()) {
            $starters[] = $pool->shift()->id;
        }

        return [
            'starters' => $starters,
            'bench' => array_values($pool->take(12)->keys()->all()),
        ];
    }

    /**
     * Replaces one side's lineup. Starters are stored keeper-first, then by
     * position, so the pitch can fill formation rows in order.
     *
     * @param  list<int>  $starters
     * @param  list<int>  $bench
     */
    public static function save(Game $game, int $teamId, array $starters, array $bench, ?int $captainId = null): void
    {
        // Each player once, starters first, so a repeated id never breaks the save.
        $starters = array_values(array_unique($starters));
        $bench = array_values(array_diff(array_unique($bench), $starters));
        $players = Player::whereIn('id', [...$starters, ...$bench])->get()->keyBy('id');

        $ordered = collect($starters)
            ->filter(fn (int $id) => $players->has($id))
            ->values()
            ->sortBy(fn (int $id, int $index) => $players[$id]->position->order() * 100 + $index)
            ->values();

        $game->lineups()->where('team_id', $teamId)->delete();

        $rows = [];
        foreach ($ordered as $sort => $id) {
            $rows[] = ['player_id' => $id, 'is_starter' => true, 'is_captain' => $id === $captainId, 'sort' => $sort];
        }
        foreach (array_values(array_filter($bench, fn (int $id) => $players->has($id))) as $i => $id) {
            $rows[] = ['player_id' => $id, 'is_starter' => false, 'is_captain' => false, 'sort' => 100 + $i];
        }

        foreach ($rows as $row) {
            $game->lineups()->create([...$row, 'team_id' => $teamId]);
        }
    }
}
