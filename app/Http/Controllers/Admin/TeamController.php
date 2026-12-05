<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrestShape;
use App\Enums\Position;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Team;
use App\Support\ChannelLimits;
use App\Support\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $search = Listing::search($request);
        $query = Listing::filter(Team::query()->inChannel($request->user()->channel_id), $search, ['name', 'short_name', 'city'])
            ->withCount('players')
            ->orderBy('name');
        $page = Listing::page($query, $request, 30, fn (Team $team) => [...$team->toSummary(), 'players_count' => $team->players_count]);

        return Inertia::render('admin/teams/Index', [
            'teams' => $page['items'],
            'pagination' => $page['pagination'],
            'search' => $search,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/teams/Edit', [
            'team' => null,
            'positions' => Position::options(),
            'crestShapes' => CrestShape::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($limit = ChannelLimits::reached($request->user(), 'teams')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $limit]);

            return back();
        }

        $team = new Team;
        $team->channel_id = $request->user()->channel_id;
        $team->fill($this->validated($request, $team));
        $this->applyCrest($request, $team);
        $team->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time criado. Agora cadastre o elenco.']);

        return to_route('admin.teams.edit', $team);
    }

    public function edit(Team $team): Response
    {
        return Inertia::render('admin/teams/Edit', [
            'team' => [
                ...$team->toSummary(),
                'crest_link' => $team->crest_link,
                'players' => $team->players->map->toSummary(),
            ],
            'positions' => Position::options(),
            'crestShapes' => CrestShape::options(),
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $team->fill($this->validated($request, $team));
        $this->applyCrest($request, $team);
        $team->save();
        $this->broadcastGamesOf($team);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time atualizado.']);

        return back();
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        if (Game::where('home_team_id', $team->id)->orWhere('away_team_id', $team->id)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este time tem jogos cadastrados. Exclua os jogos antes.']);

            return back();
        }

        $team->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time excluído.']);

        return $team->channel_id !== $request->user()->channel_id ? back() : to_route('admin.teams.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Team $team): array
    {
        $source = $request->input('crest_source');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'short_name' => ['required', 'string', 'max:4'],
            'city' => ['nullable', 'string', 'max:80'],
            'coach' => ['nullable', 'string', 'max:80'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'crest_shape' => ['required', Rule::enum(CrestShape::class)],
            'crest_source' => ['required', Rule::in(['none', 'upload', 'link'])],
            // A new file is only needed when the team does not already have an uploaded crest.
            'crest_file' => [
                Rule::requiredIf($source === 'upload' && ! $team->crest_path),
                'nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048',
            ],
            'crest_link' => [
                Rule::requiredIf($source === 'link'),
                'nullable', 'url:http,https', 'max:2048',
            ],
        ], [
            'crest_file.required' => 'Escolha uma imagem para o escudo oficial.',
            'crest_link.required' => 'Cole o link da imagem do escudo oficial.',
            'crest_link.url' => 'O link precisa começar com http:// ou https://.',
        ], [
            'name' => 'nome',
            'short_name' => 'sigla',
            'primary_color' => 'cor principal',
            'secondary_color' => 'cor secundária',
            'crest_shape' => 'formato do escudo',
            'crest_source' => 'escudo oficial',
            'crest_file' => 'imagem do escudo',
            'crest_link' => 'link do escudo',
        ]);

        $data['short_name'] = mb_strtoupper($data['short_name']);

        return Arr::only($data, ['name', 'short_name', 'city', 'coach', 'primary_color', 'secondary_color', 'crest_shape']);
    }

    /** Point the team at its official crest: a fresh upload, a link, the file it already had, or nothing. */
    private function applyCrest(Request $request, Team $team): void
    {
        $source = $request->input('crest_source');

        if ($source === 'upload' && ! $request->hasFile('crest_file')) {
            $team->crest_link = null;

            return;
        }

        $path = null;
        if ($source === 'upload') {
            $path = $request->file('crest_file')->store('crests', 'public');
            if ($path === false) {
                throw ValidationException::withMessages(['crest_file' => 'Não foi possível salvar a imagem do escudo. Tente de novo.']);
            }
        }

        $team->deleteUploadedCrest();
        $team->crest_path = $path;
        $team->crest_link = $source === 'link' ? $request->input('crest_link') : null;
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
