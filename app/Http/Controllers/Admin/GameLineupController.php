<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Support\LineupBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GameLineupController extends Controller
{
    public function update(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'side' => ['required', Rule::in(['home', 'away'])],
            'formation' => ['required', Rule::in(config('lanceaovivo.formations'))],
            'starters' => ['required', 'array', 'size:11'],
            'starters.*' => ['integer', 'distinct'],
            'bench' => ['present', 'array', 'max:15'],
            'bench.*' => ['integer', 'distinct'],
            'captain_id' => ['nullable', 'integer'],
        ], [
            'starters.size' => 'Escale exatamente 11 titulares (hoje são :input).',
        ], [
            'starters' => 'titulares',
            'bench' => 'reservas',
            'formation' => 'formação',
        ]);

        $teamId = $data['side'] === 'home' ? $game->home_team_id : $game->away_team_id;
        $starters = array_values(array_map('intval', $data['starters']));
        $bench = array_values(array_map('intval', $data['bench']));

        $all = [...$starters, ...$bench];
        $roster = $game->{$data['side'].'Team'}->players()->pluck('id')->all();

        if (count($all) !== count(array_unique($all))) {
            throw ValidationException::withMessages(['bench' => 'Um jogador não pode ser titular e reserva ao mesmo tempo.']);
        }
        if (array_diff($all, $roster)) {
            throw ValidationException::withMessages(['starters' => 'Há jogadores que não são deste elenco.']);
        }
        if ($data['captain_id'] && ! in_array((int) $data['captain_id'], $starters, true)) {
            throw ValidationException::withMessages(['captain_id' => 'O capitão precisa estar entre os titulares.']);
        }

        LineupBuilder::save($game, $teamId, $starters, $bench, $data['captain_id'] ? (int) $data['captain_id'] : null);
        $game->update([$data['side'].'_formation' => $data['formation']]);
        $game->broadcastChange();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Escalação publicada.']);

        return back();
    }
}
