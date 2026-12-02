<?php

namespace App\Http\Controllers\Hosted;

use App\Enums\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Support\Hosted;
use App\Support\LiveCache;
use App\Support\MatchMeta;
use Inertia\Inertia;
use Inertia\Response;

/** meu.lanceaovivo.com.br: what channels are, sign up, and games live on channels now. */
class LandingController extends Controller
{
    public function __invoke(): Response
    {
        $live = LiveCache::channelsLive(fn () => Game::query()
            ->whereNotNull('channel_id')
            ->whereHas('channel', fn ($q) => $q->whereNull('suspended_at'))
            ->whereIn('status', [GameStatus::FirstHalf, GameStatus::HalfTime, GameStatus::SecondHalf])
            ->with('homeTeam', 'awayTeam', 'channel')
            ->orderBy('kickoff_at')
            ->limit(6)
            ->get()
            ->map(fn (Game $game) => [...$game->toSummary(), 'channel_name' => $game->channel?->name])
            ->values()
            ->all());

        return Inertia::render('hosted/Landing', [
            'domain' => Hosted::domain(),
            'live' => $live,
            'limits' => config('lanceaovivo.channel_limits'),
        ])->withViewData(['meta' => MatchMeta::forHosted()]);
    }
}
