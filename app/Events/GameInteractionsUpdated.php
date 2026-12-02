<?php

namespace App\Events;

use App\Models\Game;
use App\Support\FanInteractions;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Poll and reaction counts only: much lighter than the full match state. */
class GameInteractionsUpdated implements ShouldBroadcastNow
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
        return 'interactions.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['interactions' => FanInteractions::tallies($this->game)];
    }
}
