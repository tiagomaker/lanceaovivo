<?php

namespace App\Events;

use App\Models\Game;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Scoreboard-only update for the match list, so the home page stays light. */
class GameSummaryUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public Game $game) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        // Each channel's list only hears its own games; the main site hears the rest.
        return [new Channel($this->game->channel_id ? "channel.{$this->game->channel_id}.games" : 'games')];
    }

    public function broadcastAs(): string
    {
        return 'game.summary';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['game' => $this->game->toSummary()];
    }
}
