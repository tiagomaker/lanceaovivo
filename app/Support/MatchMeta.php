<?php

namespace App\Support;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Models\Channel;
use App\Models\Game;
use App\Models\GameEvent;
use Illuminate\Support\Str;

/**
 * Builds the <head> tags that link previews (WhatsApp, X, Facebook, Telegram)
 * and search engines read. Crawlers do not run JavaScript, so everything here
 * is rendered by Blade on the first request.
 */
final class MatchMeta
{
    public const TIMEZONE = 'America/Sao_Paulo';

    /** @return array<string, mixed> */
    public static function forGame(Game $game): array
    {
        $game->loadMissing('homeTeam', 'awayTeam', 'events.player');

        $home = $game->homeTeam->name;
        $away = $game->awayTeam->name;
        $score = "{$home} {$game->home_score} x {$game->away_score} {$away}";
        $kickoff = $game->kickoff_at->setTimezone(self::TIMEZONE)->settings(['locale' => 'pt_BR']);
        $when = $kickoff->isoFormat('dddd, DD/MM').' às '.self::hour($kickoff->format('H:i'));

        $title = match (true) {
            $game->status === GameStatus::Finished => "Fim de jogo: {$score}",
            $game->status->isLive() => "Ao vivo: {$score}",
            default => "{$home} x {$away}",
        };

        $where = collect([$game->competition, $game->round])->filter()->implode(', ');
        $venue = $game->venue ? " no {$game->venue}" : '';
        $extras = ($game->show_stats ?? true) ? 'escalações e estatísticas' : 'escalações';

        $description = match (true) {
            $game->status === GameStatus::Finished => "Fim de jogo pela {$where}{$venue}. "
                .self::goalsSentence($game)
                ."Veja a narração completa, {$extras}.",
            $game->status->isLive() => "Placar ao vivo pela {$where} ({$game->status->label()}). "
                .self::goalsSentence($game)
                ."Acompanhe a narração lance a lance, {$extras}.",
            default => "{$where}. ".Str::ucfirst($when)." (Brasília){$venue}. "
                ."Acompanhe a narração lance a lance, {$extras}.",
        };

        $url = $game->publicUrl();
        $image = extension_loaded('gd')
            ? route('games.image', ['game' => $game, 'v' => self::imageVersion($game)])
            : url('og-image.png');

        $imageAlt = $game->status === GameStatus::Scheduled
            ? "{$home} x {$away}, {$when}"
            : "Placar: {$score}";

        return [
            'title' => $title,
            'description' => Str::limit($description, 297),
            'url' => $url,
            'image' => $image,
            'image_alt' => $imageAlt,
            'type' => 'website',
            'json_ld' => self::sportsEvent($game, $title, $description, $url, $image),
        ];
    }

    /** @return array<string, mixed> */
    public static function forHome(int $liveCount): array
    {
        $now = match ($liveCount) {
            0 => '',
            1 => ' Um jogo ao vivo agora.',
            default => " {$liveCount} jogos ao vivo agora.",
        };

        return [
            'document_title' => 'Jogos',
            'title' => config('app.name').': futebol narrado minuto a minuto',
            'description' => 'Placar em tempo real, narração lance a lance, escalações e estatísticas das partidas.'.$now,
            'url' => route('home'),
            'image' => url('og-image.png'),
            'image_alt' => config('app.name').': narração de futebol ao vivo',
            'type' => 'website',
        ];
    }

    /** @return array<string, mixed> */
    public static function forChannel(Channel $channel, int $liveCount): array
    {
        $now = match ($liveCount) {
            0 => '',
            1 => ' Um jogo ao vivo agora.',
            default => " {$liveCount} jogos ao vivo agora.",
        };

        return [
            'document_title' => $channel->name,
            'title' => "{$channel->name}: jogos narrados ao vivo",
            'description' => "Placar em tempo real, narração lance a lance e escalações dos jogos de {$channel->name}.".$now,
            'url' => $channel->url(),
            'image' => url('og-image.png'),
            'image_alt' => "{$channel->name} no ".config('app.name'),
            'type' => 'website',
        ];
    }

    /** @return array<string, mixed> */
    public static function forHosted(): array
    {
        return [
            'document_title' => 'Crie sua transmissão',
            'title' => 'Narre seus jogos ao vivo no '.config('app.name'),
            'description' => 'Crie seu canal de graça: cadastre times e escalações, narre lance a lance e compartilhe a página do jogo com placar em tempo real.',
            'url' => route('hosted.home'),
            'image' => url('og-image.png'),
            'image_alt' => config('app.name').': narração de futebol ao vivo',
            'type' => 'website',
        ];
    }

    /**
     * Changes whenever the picture would change, so chat apps that cache
     * previews by URL fetch a fresh image after a goal.
     */
    public static function imageVersion(Game $game): string
    {
        return substr(md5(implode('|', [
            $game->status->value,
            $game->home_score,
            $game->away_score,
            $game->kickoff_at->getTimestamp(),
            $game->updated_at?->getTimestamp(),
            $game->homeTeam->updated_at?->getTimestamp(),
            $game->awayTeam->updated_at?->getTimestamp(),
        ])), 0, 10);
    }

    /**
     * Scorers per side, oldest goal first, in the same format as the match page:
     * "Silva 23', Souza 45+2' (pên)". An own goal counts for the other team.
     *
     * @return array{home: list<string>, away: list<string>}
     */
    public static function scorers(Game $game): array
    {
        $lines = ['home' => [], 'away' => []];

        $events = $game->events
            ->filter(fn (GameEvent $e) => $e->type->isGoal() && $e->team_id)
            ->sortBy(fn (GameEvent $e) => sprintf(
                '%d-%03d-%03d-%010d',
                in_array($e->period, [GameStatus::SecondHalf, GameStatus::Finished], true) ? 1 : 0,
                $e->minute,
                $e->extra_minute ?? 0,
                $e->id,
            ));

        foreach ($events as $event) {
            $forHome = $event->team_id === $game->home_team_id;
            if ($event->type === EventType::OwnGoal) {
                $forHome = ! $forHome;
            }

            $name = $event->player ? self::surname($event->player->name) : 'Gol';
            $minute = $event->extra_minute ? "{$event->minute}+{$event->extra_minute}'" : "{$event->minute}'";
            $suffix = match ($event->type) {
                EventType::PenaltyGoal => ' (pên)',
                EventType::OwnGoal => ' (contra)',
                default => '',
            };

            $lines[$forHome ? 'home' : 'away'][] = "{$name} {$minute}{$suffix}";
        }

        return $lines;
    }

    public static function surname(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [$name];

        return count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $parts[0];
    }

    private static function goalsSentence(Game $game): string
    {
        $scorers = self::scorers($game);
        $sides = [];

        if ($scorers['home']) {
            $sides[] = $game->homeTeam->name.': '.implode(', ', $scorers['home']);
        }
        if ($scorers['away']) {
            $sides[] = $game->awayTeam->name.': '.implode(', ', $scorers['away']);
        }

        return $sides ? 'Gols de '.implode('; ', $sides).'. ' : '';
    }

    /** "16:00" → "16h", "19:30" → "19h30". */
    private static function hour(string $time): string
    {
        [$h, $m] = explode(':', $time);

        return $m === '00' ? "{$h}h" : "{$h}h{$m}";
    }

    /** @return array<string, mixed> */
    private static function sportsEvent(Game $game, string $title, string $description, string $url, string $image): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'SportsEvent',
            'name' => "{$game->homeTeam->name} x {$game->awayTeam->name}",
            'description' => $description,
            'url' => $url,
            'image' => [$image],
            'startDate' => $game->kickoff_at->setTimezone(self::TIMEZONE)->toIso8601String(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'sport' => 'Futebol',
            'homeTeam' => ['@type' => 'SportsTeam', 'name' => $game->homeTeam->name],
            'awayTeam' => ['@type' => 'SportsTeam', 'name' => $game->awayTeam->name],
            'superEvent' => ['@type' => 'SportsEvent', 'name' => $game->competition],
        ];

        if ($game->venue) {
            $data['location'] = ['@type' => 'Place', 'name' => $game->venue];
        }

        return $data;
    }
}
