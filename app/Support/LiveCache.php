<?php

namespace App\Support;

use App\Models\Game;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived copies of what every visitor of a match or a games list asks
 * for. Without a WebSocket server each open page reloads these every few
 * seconds, so a busy match would otherwise rebuild the same data for every
 * visitor. Anything a narrator or a feed changes goes through
 * Game::broadcastChange(), which forgets the copies right away; the expiry
 * only covers changes that don't (a player renamed, a new game added).
 *
 * The cache store keeps plain arrays only (serializable_classes is off), so
 * nothing here caches models or collections.
 */
class LiveCache
{
    /** A match page: score, lineups and narration. */
    public const GAME_SECONDS = 30;

    /** Fan votes and reactions arrive all the time; a few seconds behind is fine. */
    public const INTERACTIONS_SECONDS = 5;

    /** Live, upcoming and finished lists. */
    public const LISTS_SECONDS = 15;

    /** @return array<string, mixed> */
    public static function game(Game $game): array
    {
        return self::stamped(Cache::remember(self::gameKey($game->id), self::GAME_SECONDS, fn () => $game->toPayload()));
    }

    /** @return array<string, mixed> */
    public static function interactions(Game $game): array
    {
        $tallies = Cache::remember(
            self::interactionsKey($game->id),
            self::INTERACTIONS_SECONDS,
            fn () => self::storable(FanInteractions::tallies($game)),
        );

        return self::readable($tallies);
    }

    /**
     * A visitor just voted and the tallies were counted fresh for them: keep
     * that count for everyone else instead of counting again.
     *
     * @param  array<string, mixed>  $tallies
     */
    public static function putInteractions(Game $game, array $tallies): void
    {
        Cache::put(self::interactionsKey($game->id), self::storable($tallies), self::INTERACTIONS_SECONDS);
    }

    /**
     * GameLists::for(), shared by everyone on the same site or channel.
     *
     * @return array{live: Collection<int, array<string, mixed>>, upcoming: Collection<int, array<string, mixed>>, finished: Collection<int, array<string, mixed>>}
     */
    public static function lists(?int $channelId): array
    {
        $lists = Cache::remember(self::listsKey($channelId), self::LISTS_SECONDS, fn () => array_map(
            fn (Collection $games) => $games->all(),
            GameLists::for($channelId),
        ));

        return [
            'live' => collect($lists['live'])->map(self::stamped(...)),
            'upcoming' => collect($lists['upcoming'])->map(self::stamped(...)),
            'finished' => collect($lists['finished'])->map(self::stamped(...)),
        ];
    }

    /**
     * Live games across every channel, for the channels landing page.
     *
     * @param  Closure(): array<int, array<string, mixed>>  $build
     * @return array<int, array<string, mixed>>
     */
    public static function channelsLive(Closure $build): array
    {
        return array_map(self::stamped(...), Cache::remember('live:channels-live', self::LISTS_SECONDS, $build));
    }

    /** The match changed: its page and the lists showing it rebuild on the next visit. */
    public static function forget(Game $game): void
    {
        Cache::forget(self::gameKey($game->id));
        Cache::forget(self::interactionsKey($game->id));
        Cache::forget(self::listsKey($game->channel_id));

        if ($game->channel_id !== null) {
            Cache::forget('live:channels-live');
        }
    }

    /**
     * The page's clock counts from server_time, so a shared copy says what
     * time it is now, not when the copy was made.
     *
     * @param  array<string, mixed>  $game
     * @return array<string, mixed>
     */
    private static function stamped(array $game): array
    {
        return [...$game, 'server_time' => now()->toIso8601String()];
    }

    private static function gameKey(int $id): string
    {
        return "live:game:{$id}";
    }

    private static function interactionsKey(int $id): string
    {
        return "live:interactions:{$id}";
    }

    private static function listsKey(?int $channelId): string
    {
        return 'live:lists:'.($channelId ?? 'main');
    }

    /**
     * Reactions are an object so an empty set still reaches the page as {};
     * the cache stores them as an array.
     *
     * @param  array<string, mixed>  $tallies
     * @return array<string, mixed>
     */
    private static function storable(array $tallies): array
    {
        return [...$tallies, 'reactions' => (array) $tallies['reactions']];
    }

    /**
     * @param  array<string, mixed>  $tallies
     * @return array<string, mixed>
     */
    private static function readable(array $tallies): array
    {
        return [...$tallies, 'reactions' => (object) $tallies['reactions']];
    }
}
