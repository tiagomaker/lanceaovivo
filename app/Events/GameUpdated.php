<?php

namespace App\Events;

use App\Models\Game;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Full match state, sent to the match page on every change the narrator makes. */
class GameUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public Game $game) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel("games.{$this->game->id}")];
    }

    public function broadcastAs(): string
    {
        return 'game.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['game' => $this->game->toPayload()];
    }
}
