<?php

namespace App\Support;

use App\Enums\GameStatus;
use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The live, upcoming and finished lists of a games page. */
final class GameLists
{
    /**
     * Games of one channel, or of the main site (null).
     *
     * @return array{live: Collection<int, array<string, mixed>>, upcoming: Collection<int, array<string, mixed>>, finished: Collection<int, array<string, mixed>>}
     */
    public static function for(?int $channelId): array
    {
        $games = fn () => Game::query()->inChannel($channelId)->with('homeTeam', 'awayTeam', 'channel');
        $summaries = fn (Builder $query) => self::summaries($query);

        return [
            'live' => $summaries($games()
                ->whereIn('status', [GameStatus::FirstHalf, GameStatus::HalfTime, GameStatus::SecondHalf])
                ->orderBy('kickoff_at')),
            'upcoming' => $summaries($games()
                ->where('status', GameStatus::Scheduled)
                ->orderBy('kickoff_at')
                ->limit(8)),
            'finished' => $summaries($games()
                ->where('status', GameStatus::Finished)
                ->orderByDesc('kickoff_at')
                ->limit(8)),
        ];
    }

    /**
     * @param  Builder<Game>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private static function summaries(Builder $query): Collection
    {
        return $query->get()->map(fn (Game $game) => $game->toSummary())->values()->toBase();
    }
}
