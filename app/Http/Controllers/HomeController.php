<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Support\MatchMeta;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        $summaries = fn ($query) => $query->with('homeTeam', 'awayTeam')->get()
            ->map(fn (Game $game) => $game->toSummary())->values();

        $live = $summaries(Game::query()
            ->whereIn('status', [GameStatus::FirstHalf, GameStatus::HalfTime, GameStatus::SecondHalf])
            ->orderBy('kickoff_at'));

        return Inertia::render('Home', [
            'live' => $live,
            'upcoming' => $summaries(Game::query()
                ->where('status', GameStatus::Scheduled)
                ->orderBy('kickoff_at')
                ->limit(8)),
            'finished' => $summaries(Game::query()
                ->where('status', GameStatus::Finished)
                ->orderByDesc('kickoff_at')
                ->limit(8)),
        ])->withViewData(['meta' => MatchMeta::forHome($live->count())]);
    }
}
