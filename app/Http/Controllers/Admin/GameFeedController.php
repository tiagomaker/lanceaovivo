<?php

namespace App\Http\Controllers\Admin;

use App\Feeds\FeedException;
use App\Feeds\FeedManager;
use App\Feeds\FeedSynchronizer;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameFeed;
use App\Support\ChannelLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The "Narração automática" card on the live screen. */
class GameFeedController extends Controller
{
    /** Connects a match to an online source from a pasted link. */
    public function store(Request $request, Game $game, FeedManager $feeds, FeedSynchronizer $synchronizer): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:2048'],
        ], [], ['url' => 'link']);

        try {
            $reference = $feeds->resolve($data['url']);
        } catch (FeedException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        $taken = GameFeed::query()
            ->where('provider', $reference->provider)
            ->where('external_id', $reference->externalId)
            ->where('game_id', '!=', $game->id)
            ->whereHas('game', fn ($q) => $q->inChannel($game->channel_id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['url' => 'Esse jogo da fonte já está ligado a outra partida do painel.']);
        }
        if (! $game->feed?->enabled && ($limit = ChannelLimits::reached($request->user(), 'feeds'))) {
            throw ValidationException::withMessages(['url' => $limit]);
        }

        $game->feed()->delete();
        $feed = $game->feed()->create([
            'provider' => $reference->provider,
            'external_id' => $reference->externalId,
            'league' => $reference->league,
            'source_url' => $reference->url,
            'interval_seconds' => GameFeed::INTERVALS[0],
            'next_sync_at' => now(),
        ]);

        return $this->runSync($synchronizer, $feed, 'Fonte conectada. A narração automática já está ligada.');
    }

    public function update(Request $request, Game $game): RedirectResponse
    {
        $feed = $game->feed ?? abort(404);

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'interval_seconds' => ['sometimes', 'integer', Rule::in(GameFeed::INTERVALS)],
            'options' => ['sometimes', 'array'],
            'options.*' => ['boolean'],
        ]);

        if (isset($data['options'])) {
            $data['options'] = array_merge(
                $feed->optionsWithDefaults(),
                array_map('boolval', array_intersect_key($data['options'], GameFeed::OPTIONS)),
            );
        }

        if (($data['enabled'] ?? false) && ! $feed->enabled) {
            if ($limit = ChannelLimits::reached($request->user(), 'feeds')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $limit]);

                return back();
            }

            $data += ['failures' => 0, 'last_error' => null];
            $data['next_sync_at'] = now();
        }

        if (isset($data['interval_seconds']) && $feed->last_synced_at) {
            $data['next_sync_at'] = $feed->last_synced_at->addSeconds($data['interval_seconds'] - 5);
        }

        $feed->update($data);

        return back();
    }

    public function sync(Game $game, FeedSynchronizer $synchronizer): RedirectResponse
    {
        $feed = $game->feed ?? abort(404);

        return $this->runSync($synchronizer, $feed);
    }

    public function destroy(Game $game): RedirectResponse
    {
        $game->feed()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fonte desconectada. Os lances já importados continuam na narração.']);

        return back();
    }

    private function runSync(FeedSynchronizer $synchronizer, GameFeed $feed, ?string $success = null): RedirectResponse
    {
        try {
            $result = $synchronizer->sync($feed);
        } catch (FeedException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        $news = $result['created'] + $result['updated'] + $result['deleted'];
        Inertia::flash('toast', ['type' => 'success', 'message' => $success ?? match (true) {
            $news > 0 => sprintf('Atualizado: %d novos lances, %d corrigidos, %d removidos.', $result['created'], $result['updated'], $result['deleted']),
            $result['changed'] => 'Placar, escalações ou estatísticas atualizados.',
            default => 'Nada novo na fonte por enquanto.',
        }]);

        return back();
    }
}
