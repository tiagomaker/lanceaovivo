<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\Position;
use App\Http\Controllers\Controller;
use App\Jobs\SendGoalNotification;
use App\Models\Game;
use App\Models\GameFeed;
use App\Models\Player;
use App\Support\FanInteractions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GameLiveController extends Controller
{
    private const ORDER = [
        GameStatus::Scheduled->value => 0,
        GameStatus::FirstHalf->value => 1,
        GameStatus::HalfTime->value => 2,
        GameStatus::SecondHalf->value => 3,
        GameStatus::Finished->value => 4,
    ];

    public function show(Game $game): Response
    {
        $game->loadMissing('homeTeam.players', 'awayTeam.players');

        return Inertia::render('admin/games/Live', [
            'game' => $game->toPayload(),
            'rosters' => [
                'home' => $game->homeTeam->players->map(fn (Player $p) => $p->toSummary())->values(),
                'away' => $game->awayTeam->players->map(fn (Player $p) => $p->toSummary())->values(),
            ],
            'eventTypes' => EventType::options(),
            'positions' => Position::options(),
            'formations' => config('lanceaovivo.formations'),
            'feed' => fn () => $game->feed?->toPanel(),
            'feedOptions' => collect(GameFeed::OPTIONS)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'feedIntervals' => GameFeed::INTERVALS,
            'interactions' => fn () => FanInteractions::tallies($game),
            'goalAlerts' => fn () => [
                'enabled' => SendGoalNotification::enabled(),
                'followers' => $game->pushSubscriptions()->count(),
            ],
        ]);
    }

    /**
     * Moves the match along (kickoff, half time, second half, full time) and/or
     * nudges the running clock to match the stadium clock.
     */
    public function status(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(GameStatus::class)],
            'minute' => ['nullable', 'integer', 'min:1', 'max:130'],
        ], [], ['minute' => 'minuto']);

        $to = GameStatus::from($data['status']);
        $from = $game->status;
        [$endMinute, $endExtra] = $game->currentMinute();

        if ($to !== $from) {
            $game->status = $to;
            $game->period_started_at = $to->isRunning() ? now() : null;
        }

        if (isset($data['minute']) && $to->isRunning()) {
            $base = $to->baseMinute();
            $minute = max($base + 1, (int) $data['minute']);
            $game->period_started_at = now()->subSeconds(($minute - $base - 1) * 60);
        }

        $game->save();

        $movedForward = self::ORDER[$to->value] > self::ORDER[$from->value];
        if ($movedForward && $text = $to->whistleText()) {
            $startsPeriod = $to->isRunning();
            $game->events()->create([
                'type' => EventType::Whistle,
                'period' => $startsPeriod ? $to : $from,
                'minute' => $startsPeriod ? $to->baseMinute() + 1 : $endMinute,
                'extra_minute' => $startsPeriod ? null : $endExtra,
                'text' => $to === GameStatus::Finished ? $this->finalWhistle($game) : $text,
            ]);
        }

        $game->broadcastChange();

        return back();
    }

    private function finalWhistle(Game $game): string
    {
        $game->loadMissing('homeTeam', 'awayTeam');

        return sprintf(
            'Fim de jogo! %s %d x %d %s.',
            $game->homeTeam->name,
            $game->home_score,
            $game->away_score,
            $game->awayTeam->name,
        );
    }
}
