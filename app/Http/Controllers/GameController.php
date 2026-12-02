<?php

namespace App\Http\Controllers;

use App\Feeds\Standings;
use App\Jobs\SendGoalNotification;
use App\Models\Channel;
use App\Models\EventReaction;
use App\Models\Game;
use App\Support\FanInteractions;
use App\Support\LiveCache;
use App\Support\MatchMeta;
use App\Support\Visitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    /** Main site: /5/gremio-x-mirassol-campeonato-brasileiro */
    public function show(Request $request, Game $game, ?string $slug = null): Response|RedirectResponse
    {
        return $this->render($request, $game);
    }

    /** A channel's game: meu.lanceaovivo.com.br/canal/5/gremio-x-mirassol */
    public function showInChannel(Request $request, Channel $channel, Game $game, ?string $slug = null): Response|RedirectResponse
    {
        return $this->render($request, $game);
    }

    private function render(Request $request, Game $game): Response|RedirectResponse
    {
        abort_if($game->channel?->isSuspended(), 404);

        // One address per match: a missing or outdated slug (a team renamed), the
        // wrong domain or the wrong channel moves to the current one.
        $canonical = $game->publicUrl();
        if ($request->url() !== $canonical) {
            $query = $request->getQueryString();

            return redirect($canonical.($query ? "?{$query}" : ''), 301);
        }

        return Inertia::render('games/Show', [
            'game' => fn () => LiveCache::game($game),
            'channel' => $game->channel?->toSummary(),
            'interactions' => fn () => LiveCache::interactions($game),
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
