<?php

namespace App\Support;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameFeed;
use App\Models\Team;
use App\Models\User;

/**
 * Caps on what one channel can hold, so a single sign-up cannot fill the
 * server. The main site has none.
 */
final class ChannelLimits
{
    /**
     * Why the user's channel cannot take one more, or null when it can.
     *
     * @param  'teams'|'games'|'members'|'feeds'  $what
     */
    public static function reached(User $user, string $what): ?string
    {
        $channelId = $user->channel_id;
        if ($channelId === null) {
            return null;
        }

        $max = (int) (config('lanceaovivo.channel_limits', [])[$what] ?? 0);

        $count = match ($what) {
            'teams' => Team::query()->inChannel($channelId)->count(),
            'games' => Game::query()->inChannel($channelId)->count(),
            'members' => User::query()->inChannel($channelId)->count(),
            'feeds' => GameFeed::query()
                ->where('enabled', true)
                ->whereHas('game', fn ($q) => $q->inChannel($channelId)->where('status', '!=', GameStatus::Finished))
                ->count(),
        };

        if ($count < $max) {
            return null;
        }

        return match ($what) {
            'teams' => "Seu canal chegou ao limite de {$max} times. Exclua algum para cadastrar outro.",
            'games' => "Seu canal chegou ao limite de {$max} jogos. Exclua jogos antigos para criar outros.",
            'members' => "Seu canal chegou ao limite de {$max} pessoas na equipe.",
            'feeds' => "Seu canal pode ter até {$max} jogos com narração automática ligada ao mesmo tempo. Desligue a de algum jogo que ainda não terminou.",
        };
    }
}
