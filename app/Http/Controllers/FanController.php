<?php

namespace App\Http\Controllers;

use App\Models\EventReaction;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameVote;
use App\Support\FanInteractions;
use App\Support\LiveCache;
use App\Support\Visitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Votes and reactions from people watching the public match page (JSON, called with fetch). */
class FanController extends Controller
{
    public function winner(Request $request, Game $game): JsonResponse
    {
        $data = $request->validate(['choice' => ['required', Rule::in(['home', 'draw', 'away'])]]);

        if (! FanInteractions::winnerOpen($game)) {
            throw ValidationException::withMessages(['choice' => 'A votação "Quem vence?" está fechada.']);
        }

        return $this->vote($request, $game, GameVote::WINNER, $data['choice']);
    }

    public function mvp(Request $request, Game $game): JsonResponse
    {
        $data = $request->validate(['player_id' => ['required', 'integer']]);

        if (! FanInteractions::mvpOpen($game)) {
            throw ValidationException::withMessages(['player_id' => 'A votação do craque abre no segundo tempo.']);
        }
        if (! $game->lineups()->where('player_id', $data['player_id'])->exists()) {
            throw ValidationException::withMessages(['player_id' => 'Esse jogador não está na partida.']);
        }

        return $this->vote($request, $game, GameVote::MVP, (string) $data['player_id']);
    }

    /** Tapping a reaction again takes it back. */
    public function react(Request $request, Game $game, GameEvent $event): JsonResponse
    {
        abort_unless($event->game_id === $game->id, 404);
        abort_unless($game->interactions_enabled, 403);

        $data = $request->validate(['emoji' => ['required', Rule::in(array_keys(EventReaction::EMOJIS))]]);
        $attributes = ['game_event_id' => $event->id, 'emoji' => $data['emoji'], 'voter' => Visitor::id($request)];

        $existing = EventReaction::query()->where($attributes)->first();
        $existing ? $existing->delete() : EventReaction::create([...$attributes, 'game_id' => $game->id]);

        return $this->respond($request, $game);
    }

    private function vote(Request $request, Game $game, string $kind, string $choice): JsonResponse
    {
        GameVote::query()->updateOrCreate(
            ['game_id' => $game->id, 'kind' => $kind, 'voter' => Visitor::id($request)],
            ['choice' => $choice],
        );

        return $this->respond($request, $game);
    }

    /** Fresh counts for everyone watching, and for this visitor their own choices too. */
    private function respond(Request $request, Game $game): JsonResponse
    {
        FanInteractions::broadcast($game);

        $tallies = FanInteractions::tallies($game);
        LiveCache::putInteractions($game, $tallies);

        return response()->json([
            'interactions' => $tallies,
            'mine' => FanInteractions::mine($game, Visitor::id($request)),
        ]);
    }
}
