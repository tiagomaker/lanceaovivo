<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Position;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/teams/Index', [
            'teams' => Team::query()->withCount('players')->orderBy('name')->get()
                ->map(fn (Team $team) => [...$team->toSummary(), 'players_count' => $team->players_count]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/teams/Edit', [
            'team' => null,
            'positions' => Position::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $team = Team::create($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time criado. Agora cadastre o elenco.']);

        return to_route('admin.teams.edit', $team);
    }

    public function edit(Team $team): Response
    {
        return Inertia::render('admin/teams/Edit', [
            'team' => [
                ...$team->toSummary(),
                'players' => $team->players->map->toSummary(),
            ],
            'positions' => Position::options(),
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $team->update($this->validated($request));
        $this->broadcastGamesOf($team);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time atualizado.']);

        return back();
    }

    public function destroy(Team $team): RedirectResponse
    {
        if (Game::where('home_team_id', $team->id)->orWhere('away_team_id', $team->id)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este time tem jogos cadastrados. Exclua os jogos antes.']);

            return back();
        }

        $team->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time excluído.']);

        return to_route('admin.teams.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'short_name' => ['required', 'string', 'max:4'],
            'city' => ['nullable', 'string', 'max:80'],
            'coach' => ['nullable', 'string', 'max:80'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [], [
            'name' => 'nome',
            'short_name' => 'sigla',
            'primary_color' => 'cor principal',
            'secondary_color' => 'cor secundária',
        ]);

        $data['short_name'] = mb_strtoupper($data['short_name']);

        return $data;
    }

    /** Team colors and names appear on live scoreboards, so push the change out. */
    private function broadcastGamesOf(Team $team): void
    {
        Game::query()
            ->where(fn ($q) => $q->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id))
            ->get()
            ->filter(fn (Game $game) => $game->status->isLive())
            ->each->broadcastChange();
    }
}
