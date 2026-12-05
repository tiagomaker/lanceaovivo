<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Team;
use App\Support\ChannelLimits;
use App\Support\LineupBuilder;
use App\Support\Listing;
use App\Support\LiveCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    /** Upcoming matches (live ones first) or finished ones, a page at a time, with a search. */
    public function index(Request $request): Response
    {
        $search = Listing::search($request);
        $finished = $request->query('situacao') === 'encerrados';
        $matches = fn (bool $done): Builder => self::search(Game::query()->inChannel($request->user()->channel_id), $search)
            ->where('status', $done ? '=' : '!=', GameStatus::Finished->value);

        $query = $finished
            ? $matches(true)->orderByDesc('kickoff_at')
            : $matches(false)->orderByRaw("case when status = 'scheduled' then 1 else 0 end")->orderBy('kickoff_at');

        $page = Listing::page($query->with('homeTeam', 'awayTeam', 'channel'), $request, 20, fn (Game $game) => $game->toSummary());

        return Inertia::render('admin/games/Index', [
            'games' => $page['items'],
            'pagination' => $page['pagination'],
            'search' => $search,
            'tab' => $finished ? 'finished' : 'upcoming',
            'counts' => [
                'upcoming' => $matches(false)->count(),
                'finished' => $matches(true)->count(),
            ],
        ]);
    }

    /**
     * Matches whose teams, competition or venue contain the search.
     *
     * @param  Builder<Game>  $query
     * @return Builder<Game>
     */
    public static function search(Builder $query, string $search): Builder
    {
        return Listing::filter($query, $search, ['competition', 'venue'], [
            'homeTeam' => ['name', 'short_name'],
            'awayTeam' => ['name', 'short_name'],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/games/Form', [
            'game' => null,
            'teams' => $this->teamOptions($request->user()->channel_id),
            'formations' => $this->formations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($limit = ChannelLimits::reached($request->user(), 'games')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $limit]);

            return back();
        }

        $game = new Game([...$this->validated($request), 'stats' => Game::defaultStats()]);
        $game->channel_id = $request->user()->channel_id;
        $game->save();

        foreach ([[$game->homeTeam, $game->home_formation], [$game->awayTeam, $game->away_formation]] as [$team, $formation]) {
            $pick = LineupBuilder::suggest($team, $formation);
            LineupBuilder::save($game, $team->id, $pick['starters'], $pick['bench']);
        }

        $game->broadcastChange();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jogo criado com escalações sugeridas. Revise antes do apito.']);

        return $this->afterSave($request, $game);
    }

    public function edit(Request $request, Game $game): Response
    {
        return Inertia::render('admin/games/Form', [
            'game' => [
                ...$game->toSummary(),
                'home_team_id' => $game->home_team_id,
                'away_team_id' => $game->away_team_id,
                'referee' => $game->referee,
                'home_formation' => $game->home_formation,
                'away_formation' => $game->away_formation,
                'kickoff_local' => $game->kickoff_at->timezone(config('lanceaovivo.timezone'))->format('Y-m-d\TH:i'),
            ],
            'teams' => $this->teamOptions($game->channel_id),
            'formations' => $this->formations(),
        ]);
    }

    public function update(Request $request, Game $game): RedirectResponse
    {
        $data = $this->validated($request, $game);
        $teamsChanged = $data['home_team_id'] != $game->home_team_id || $data['away_team_id'] != $game->away_team_id;

        if ($teamsChanged && $game->events()->exists()) {
            return back()->withErrors(['home_team_id' => 'Não dá para trocar os times de um jogo que já tem lances narrados.']);
        }

        $game->update($data);

        if ($teamsChanged) {
            $game->lineups()->delete();
        }

        $game->broadcastChange();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jogo atualizado.']);

        return $this->afterSave($request, $game);
    }

    public function destroy(Request $request, Game $game): RedirectResponse
    {
        $game->delete();
        LiveCache::forget($game);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jogo excluído.']);

        // The site master deleting a channel's game stays on that channel's page.
        return $game->channel_id !== $request->user()->channel_id ? back() : to_route('admin.games.index');
    }

    /** The live screen needs the narrate permission; whoever only schedules games goes back to the list. */
    private function afterSave(Request $request, Game $game): RedirectResponse
    {
        return $request->user()->can('narrate') ? to_route('admin.games.live', $game) : to_route('admin.games.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Game $game = null): array
    {
        // Teams come from the game's own channel (the site master may edit any).
        $channelId = $game ? $game->channel_id : $request->user()->channel_id;
        $ownTeam = Rule::exists('teams', 'id')->where(fn ($q) => $channelId === null ? $q->whereNull('channel_id') : $q->where('channel_id', $channelId));

        $data = $request->validate([
            'home_team_id' => ['required', 'integer', $ownTeam],
            'away_team_id' => ['required', 'integer', $ownTeam, 'different:home_team_id'],
            'competition' => ['required', 'string', 'max:80'],
            'round' => ['nullable', 'string', 'max:40'],
            'venue' => ['nullable', 'string', 'max:80'],
            'referee' => ['nullable', 'string', 'max:80'],
            'kickoff_local' => ['required', 'date'],
            'home_formation' => ['required', Rule::in($this->formations())],
            'away_formation' => ['required', Rule::in($this->formations())],
        ], [
            'away_team_id.different' => 'Escolha dois times diferentes.',
        ], [
            'home_team_id' => 'mandante',
            'away_team_id' => 'visitante',
            'competition' => 'competição',
            'kickoff_local' => 'data e hora',
        ]);

        $data['kickoff_at'] = now()->parse($data['kickoff_local'], config('lanceaovivo.timezone'))->utc();
        unset($data['kickoff_local']);

        return $data;
    }

    /** @return list<string> */
    private function formations(): array
    {
        return config('lanceaovivo.formations');
    }

    /** @return list<array<string, mixed>> */
    private function teamOptions(?int $channelId): array
    {
        return array_values(Team::query()->inChannel($channelId)->withCount('players')->orderBy('name')->get()
            ->map(fn (Team $team) => [...$team->toSummary(), 'players_count' => $team->players_count])
            ->all());
    }
}
