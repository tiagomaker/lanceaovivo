<?php

namespace App\Http\Controllers;

use App\Jobs\SendGoalNotification;
use App\Models\EventReaction;
use App\Models\Game;
use App\Support\FanInteractions;
use App\Support\MatchMeta;
use App\Support\Visitor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    public function show(Request $request, Game $game): Response
    {
        return Inertia::render('games/Show', [
            'game' => $game->toPayload(),
            'interactions' => fn () => FanInteractions::tallies($game),
            'mine' => fn () => FanInteractions::mine($game, Visitor::id($request)),
            'reactionEmojis' => EventReaction::EMOJIS,
            'pushKey' => SendGoalNotification::enabled() ? config('push.public_key') : null,
        ])->withViewData(['meta' => MatchMeta::forGame($game)]);
    }
}
