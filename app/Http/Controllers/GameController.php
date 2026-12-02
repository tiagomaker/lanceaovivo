<?php

namespace App\Http\Controllers;

use App\Feeds\Standings;
use App\Jobs\SendGoalNotification;
use App\Models\EventReaction;
use App\Models\Game;
use App\Support\FanInteractions;
use App\Support\MatchMeta;
use App\Support\Visitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    public function show(Request $request, Game $game, ?string $slug = null): Response|RedirectResponse
    {
        // One address per match: a missing or outdated slug (a team renamed) moves to the current one.
        if ($slug !== $game->slug()) {
            $query = $request->getQueryString();

            return redirect($game->publicUrl().($query ? "?{$query}" : ''), 301);
        }

        return Inertia::render('games/Show', [
            'game' => $game->toPayload(),
            'interactions' => fn () => FanInteractions::tallies($game),
            'mine' => fn () => FanInteractions::mine($game, Visitor::id($request)),
            'reactionEmojis' => EventReaction::EMOJIS,
            'pushKey' => SendGoalNotification::enabled() ? config('push.public_key') : null,
            // Comes after the page shows: it waits on ESPN. rescue: a failure only hides the table.
            'standings' => Inertia::defer(fn () => app(Standings::class)->forGame($game), 'standings', rescue: true),
        ])->withViewData(['meta' => MatchMeta::forGame($game)]);
    }

    /** /jogos/5, the address before readable URLs. */
    public function legacy(Game $game): RedirectResponse
    {
        return redirect($game->publicUrl(), 301);
    }
}
