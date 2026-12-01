<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Position;
use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayerController extends Controller
{
    public function store(Request $request, Team $team): RedirectResponse
    {
        $team->players()->create($this->validated($request, $team));

        return back();
    }

    public function update(Request $request, Player $player): RedirectResponse
    {
        $player->update($this->validated($request, $player->team, $player));

        return back();
    }

    public function destroy(Player $player): RedirectResponse
    {
        $player->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Team $team, ?Player $player = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'number' => [
                'required', 'integer', 'between:1,99',
                Rule::unique('players')->where('team_id', $team->id)->ignore($player?->id),
            ],
            'position' => ['required', Rule::enum(Position::class)],
        ], [
            'number.unique' => 'Já existe um jogador com essa camisa no elenco.',
        ], [
            'name' => 'nome',
            'number' => 'número',
            'position' => 'posição',
        ]);
    }
}
