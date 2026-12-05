<?php

namespace App\Http\Controllers\Admin;

use App\Feeds\Data\FeedReference;
use App\Feeds\Data\MatchListing;
use App\Feeds\FeedException;
use App\Feeds\FeedManager;
use App\Feeds\GameImporter;
use App\Http\Controllers\Controller;
use App\Models\GameFeed;
use App\Support\ChannelLimits;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** "Buscar jogos": lists fixtures from an online source and imports them with a live feed. */
class GameImportController extends Controller
{
    public function index(Request $request, FeedManager $feeds): Response
    {
        /** @var array<string, string> $leagues */
        $leagues = config('feeds.leagues');
        $timezone = config('lanceaovivo.timezone');

        // From the address bar: anything odd falls back to the defaults.
        $league = (string) (is_string($request->query('league')) ? $request->query('league') : '');
        $league = array_key_exists($league, $leagues) ? $league : array_key_first($leagues);

        $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', is_string($request->query('date')) ? $request->query('date') : '', $timezone), null, false)
            ?: CarbonImmutable::now($timezone)->startOfDay();

        $matches = [];
        $error = null;
        try {
            $matches = $feeds->provider('espn')->matches($league, $date);
        } catch (FeedException $e) {
            $error = $e->getMessage();
        }

        $imported = GameFeed::query()
            ->whereHas('game', fn ($q) => $q->inChannel($request->user()->channel_id))
            ->where('provider', 'espn')
            ->whereIn('external_id', array_map(fn (MatchListing $m) => $m->externalId, $matches))
            ->pluck('game_id', 'external_id');

        return Inertia::render('admin/games/Import', [
            'leagues' => array_map(fn (string $value, string $label) => compact('value', 'label'), array_keys($leagues), $leagues),
            'league' => $league,
            'date' => $date->format('Y-m-d'),
            'matches' => array_map(fn (MatchListing $m) => [
                ...$m->toArray(),
                'game_id' => $imported[$m->externalId] ?? null,
            ], $matches),
            'error' => $error,
        ]);
    }

    public function store(Request $request, FeedManager $feeds, GameImporter $importer): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'required_without:external_id', 'url:http,https', 'max:2048'],
            'external_id' => ['nullable', 'required_without:url', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'league' => ['nullable', 'string', Rule::in(array_keys(config('feeds.leagues')))],
        ], [], ['url' => 'link', 'external_id' => 'jogo']);

        $field = filled($data['url'] ?? null) ? 'url' : 'external_id';
        foreach (['games', 'feeds'] as $what) {
            if ($limit = ChannelLimits::reached($request->user(), $what)) {
                throw ValidationException::withMessages([$field => $limit]);
            }
        }

        try {
            $reference = filled($data['url'] ?? null)
                ? $feeds->resolve($data['url'])
                : new FeedReference('espn', $data['external_id'], $data['league'] ?? null);

            ['game' => $game, 'created' => $created, 'error' => $error] = $importer->import($reference, $request->user()->channel_id);
        } catch (FeedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'database is locked')) {
                throw $e;
            }
            report($e);

            throw ValidationException::withMessages([$field => 'O site estava ocupado salvando outros jogos e não deu tempo. Clique em Importar de novo.']);
        }

        $game->loadMissing('homeTeam', 'awayTeam');
        $match = "{$game->homeTeam->name} x {$game->awayTeam->name}";
        $toast = match (true) {
            ! $created => ['type' => 'success', 'message' => "{$match} já estava importado."],
            $error !== null => ['type' => 'error', 'message' => "{$match} foi criado, mas a primeira atualização falhou: {$error}"],
            default => ['type' => 'success', 'message' => "{$match} importado. A narração automática já está ligada."],
        };

        // The search list imports several matches side by side with plain
        // requests and stays put; each button turns into "Já importado: narrar".
        if ($request->wantsJson()) {
            return response()->json(['game_id' => $game->id, 'created' => $created, 'toast' => $toast]);
        }

        // The live screen needs the narrate permission; whoever only schedules games goes back to the list.
        $narrates = $request->user()->can('narrate');
        Inertia::flash('toast', $created || ! $narrates ? $toast : ['type' => 'success', 'message' => 'Esse jogo já estava importado. Abrindo a narração.']);

        return $narrates ? to_route('admin.games.live', $game) : to_route('admin.games.index');
    }
}
