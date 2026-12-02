<?php

namespace App\Support;

use App\Enums\GameStatus;
use App\Events\GameInteractionsUpdated;
use App\Models\EventReaction;
use App\Models\Game;
use App\Models\GameVote;
use App\Models\Player;
use Throwable;

/** Polls ("Quem vence?", "Craque do jogo") and reactions on the public match page. */
class FanInteractions
{
    /** "Quem vence?" stays open until the final whistle. */
    public static function winnerOpen(Game $game): bool
    {
        return $game->interactions_enabled && $game->status !== GameStatus::Finished;
    }

    /** "Craque do jogo" opens with the second half and stays open after the match. */
    public static function mvpOpen(Game $game): bool
    {
        return $game->interactions_enabled
            && in_array($game->status, [GameStatus::SecondHalf, GameStatus::Finished], true);
    }

    /** @return array<string, mixed> */
    public static function tallies(Game $game): array
    {
        $winner = GameVote::query()
            ->where('game_id', $game->id)->where('kind', GameVote::WINNER)
            ->selectRaw('choice, count(*) as votes')->groupBy('choice')
            ->pluck('votes', 'choice');

        $mvp = GameVote::query()
            ->where('game_id', $game->id)->where('kind', GameVote::MVP)
            ->selectRaw('choice, count(*) as votes')->groupBy('choice')
            ->orderByDesc('votes')
            ->pluck('votes', 'choice');

        $players = Player::query()->whereIn('id', $mvp->keys()->take(5)->all())->get()->keyBy('id');
        $top = [];
        foreach ($mvp->take(5) as $playerId => $votes) {
            if ($player = $players->get((int) $playerId)) {
                $top[] = [...$player->toSummary(), 'votes' => (int) $votes];
            }
        }

        $reactions = [];
        $rows = EventReaction::query()
            ->where('game_id', $game->id)
            ->selectRaw('game_event_id, emoji, count(*) as total')
            ->groupBy('game_event_id', 'emoji')
            ->get();
        foreach ($rows as $row) {
            $reactions[$row->game_event_id][$row->emoji] = (int) $row->getAttribute('total');
        }

        return [
            'winner' => [
                'home' => (int) ($winner['home'] ?? 0),
                'draw' => (int) ($winner['draw'] ?? 0),
                'away' => (int) ($winner['away'] ?? 0),
                'total' => (int) $winner->sum(),
            ],
            'mvp' => ['total' => (int) $mvp->sum(), 'top' => $top],
            'reactions' => (object) $reactions,
        ];
    }

    /**
     * What this visitor already chose, so the page can show it.
     *
     * @return array{winner: string|null, mvp: int|null, reactions: list<string>}
     */
    public static function mine(Game $game, string $voter): array
    {
        $votes = GameVote::query()->where('game_id', $game->id)->where('voter', $voter)->pluck('choice', 'kind');

        $reactions = [];
        foreach (EventReaction::query()->where('game_id', $game->id)->where('voter', $voter)->get(['game_event_id', 'emoji']) as $r) {
            $reactions[] = "{$r->game_event_id}:{$r->emoji}";
        }

        return [
            'winner' => isset($votes[GameVote::WINNER]) ? (string) $votes[GameVote::WINNER] : null,
            'mvp' => isset($votes[GameVote::MVP]) ? (int) $votes[GameVote::MVP] : null,
            'reactions' => $reactions,
        ];
    }

    public static function broadcast(Game $game): void
    {
        try {
            GameInteractionsUpdated::dispatch($game);
        } catch (Throwable $e) {
            // A WebSocket outage must never lose a vote.
            report($e);
        }
    }
}
