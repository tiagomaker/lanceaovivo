<?php

namespace App\Feeds\Providers;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Feeds\Data\EventData;
use App\Feeds\Data\FeedReference;
use App\Feeds\Data\LineupData;
use App\Feeds\Data\MatchSnapshot;
use App\Feeds\Data\PlayerData;
use App\Feeds\Data\TeamData;
use App\Feeds\FeedException;
use App\Feeds\Support\EmbeddedJson;
use Carbon\CarbonImmutable;

/**
 * ge.globo.com "tempo real" pages. The page carries the whole match in
 * `window.trv2 = {...}`: transmission (score, period, squads), plays
 * (narration, newest first) and statistics.
 */
class GeProvider extends PageProvider
{
    private const MARKER = 'window.trv2';

    /** Play types that are summaries or extras, not lances. */
    private const SKIP = ['SUMMARY_AUTOMATIC', 'POSTGAME', 'POSTGAME_HIGHLIGHT', 'STANDOUT_PLAYER'];

    public function key(): string
    {
        return 'ge';
    }

    protected function label(): string
    {
        return 'ge';
    }

    public function resolveUrl(string $url): ?FeedReference
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host !== 'ge.globo.com' && ! str_ends_with($host, '.ge.globo.com')) {
            return null;
        }

        // ge.globo.com/pr/futebol/brasileirao-serie-a/jogo/29-11-2026/coritiba-flamengo.ghtml
        if (! preg_match('~/jogo/\d{2}-\d{2}-\d{4}/[^/]+\.ghtml$~', (string) parse_url($url, PHP_URL_PATH))) {
            return null;
        }

        return new FeedReference($this->key(), $this->idFromUrl($url), null, strtok($url, '?#') ?: $url);
    }

    public function fetch(string $externalId, ?string $league = null, ?string $url = null): MatchSnapshot
    {
        $html = $this->page($url);

        $transmission = EmbeddedJson::property($html, self::MARKER, 'transmission');
        if (! is_array($transmission) || ! isset($transmission['match']['homeTeam'], $transmission['match']['awayTeam'])) {
            throw new FeedException('Não encontrei os dados do jogo nessa página do ge. Confira se é a página "tempo real" da partida.');
        }

        $plays = EmbeddedJson::property($html, self::MARKER, 'plays');
        $statistics = EmbeddedJson::property($html, self::MARKER, 'statistics');
        $match = $transmission['match'];

        $squads = [];
        $playerSide = [];
        foreach (['home' => 'homeTeam', 'away' => 'awayTeam'] as $side => $key) {
            $squads[$side] = $this->squadFrom($match['squads'][$key] ?? []);
            foreach ($squads[$side]['players'] as $player) {
                $playerSide[$player->externalId] = $side;
            }
        }

        $team = fn (string $side) => new TeamData(
            externalId: 'ge:'.$match[$side.'Team']['id'],
            name: (string) ($match[$side.'Team']['popularName'] ?? $match[$side.'Team']['name'] ?? '?'),
            shortName: mb_strtoupper(mb_substr((string) ($match[$side.'Team']['abbreviation'] ?? '???'), 0, 4)),
            primaryColor: $this->hex($match[$side.'Team']['colors']['primary'] ?? null),
            secondaryColor: $this->hex($match[$side.'Team']['colors']['secondary'] ?? null),
            logoUrl: $match[$side.'Team']['badgePng'] ?? ($match[$side.'Team']['badgeSvg'] ?? null),
            players: $squads[$side]['players'],
        );
        $teamIds = ['home' => (string) $match['homeTeam']['id'], 'away' => (string) $match['awayTeam']['id']];

        $status = $this->period($transmission['period']['id'] ?? null);
        $events = is_array($plays) ? $this->events(array_reverse($plays), $teamIds, $playerSide) : [];
        $scoreboard = $match['scoreboard'] ?? [];
        $started = $status !== null && $status !== GameStatus::Scheduled;

        return new MatchSnapshot(
            externalId: $externalId,
            home: $team('home'),
            away: $team('away'),
            status: $status,
            kickoffAt: $this->localKickoff($match['startDate'] ?? null, $match['startHour'] ?? null),
            periodStartedAt: $this->periodStart($status, $transmission),
            minute: $this->latestMinute($status, $events),
            homeScore: $started && isset($scoreboard['home']) ? (int) $scoreboard['home'] : null,
            awayScore: $started && isset($scoreboard['away']) ? (int) $scoreboard['away'] : null,
            league: null,
            competition: $match['phase']['championshipEdition']['championship']['name'] ?? null,
            venue: $match['location']['popularName'] ?? ($match['location']['name'] ?? null),
            referee: $match['referees']['referee']['popularName'] ?? ($match['referees']['referee']['name'] ?? null),
            events: $events,
            lineups: ['home' => $squads['home']['lineup'], 'away' => $squads['away']['lineup']],
            stats: is_array($statistics) ? $this->stats($statistics) : null,
            publicUrl: $url,
        );
    }

    /**
     * @param  array<string, mixed>  $squad
     * @return array{players: list<PlayerData>, lineup: LineupData|null}
     */
    private function squadFrom(array $squad): array
    {
        $map = fn (array $p) => isset($p['slug']) ? new PlayerData(
            externalId: 'ge:'.$p['slug'],
            name: (string) ($p['popularName'] ?: ($p['name'] ?? '?')),
            number: is_numeric($p['shirtNumber'] ?? null) ? (int) $p['shirtNumber'] : null,
            position: $this->position((string) ($p['position']['initials'] ?? '')),
        ) : null;

        $starters = array_values(array_filter(array_map($map, $squad['lineUp'] ?? [])));
        $bench = array_values(array_filter(array_map($map, $squad['bench'] ?? [])));

        return [
            'players' => [...$starters, ...$bench],
            'lineup' => count($starters) === 11 ? new LineupData(
                $squad['formation'] ?? null,
                array_map(fn (PlayerData $p) => $p->externalId, $starters),
                array_map(fn (PlayerData $p) => $p->externalId, $bench),
            ) : null,
        ];
    }

    private function period(?string $id): ?GameStatus
    {
        return match (true) {
            $id === null => null,
            $id === 'PRE_JOGO' => GameStatus::Scheduled,
            $id === 'PRIMEIRO_TEMPO' => GameStatus::FirstHalf,
            $id === 'INTERVALO' => GameStatus::HalfTime,
            $id === 'SEGUNDO_TEMPO', str_contains($id, 'PRORROGACAO'), str_contains($id, 'PENALT') => GameStatus::SecondHalf,
            $id === 'POS_JOGO', $id === 'ENCERRADO', $id === 'FIM_DE_JOGO' => GameStatus::Finished,
            default => null,
        };
    }

    /** @param  array<string, mixed>  $transmission */
    private function periodStart(?GameStatus $status, array $transmission): ?CarbonImmutable
    {
        if (! $status?->isRunning() || ($transmission['timerStatus'] ?? null) === 'PAUSADO' || empty($transmission['timerStart'])) {
            return null;
        }

        $start = rescue(fn () => CarbonImmutable::parse($transmission['timerStart']), null, false);

        // Only trust it when it looks like the start of a half that is being played now.
        return $start && $start->isPast() && $start->diffInMinutes(now()) < 70 ? $start : null;
    }

    /** @param  list<EventData>  $events */
    private function latestMinute(?GameStatus $status, array $events): ?int
    {
        if (! $status?->isRunning()) {
            return null;
        }

        $minutes = array_map(
            fn (EventData $e) => $e->minute + ($e->extraMinute ?? 0),
            array_filter($events, fn (EventData $e) => $e->period === $status),
        );

        return $minutes ? max($minutes) : null;
    }

    /**
     * @param  array<mixed>  $plays  oldest first
     * @param  array{home: string, away: string}  $teamIds
     * @param  array<string, 'home'|'away'>  $playerSide
     * @return list<EventData>
     */
    private function events(array $plays, array $teamIds, array $playerSide): array
    {
        $events = [];
        foreach ($plays as $play) {
            if (! is_array($play)) {
                continue;
            }

            $kind = (string) ($play['playType']['id'] ?? 'NORMAL');
            if (! isset($play['id']) || in_array($kind, self::SKIP, true)) {
                continue;
            }

            $details = is_array($play['details'] ?? null) ? $play['details'] : [];
            $detail = strtoupper((string) ($details['kind'] ?? ''));
            $type = match ($kind) {
                'GOAL' => match (true) {
                    str_contains($detail, 'OWN') || str_contains($detail, 'CONTRA') => EventType::OwnGoal,
                    str_contains($detail, 'PENAL') => EventType::PenaltyGoal,
                    default => EventType::Goal,
                },
                'CARD' => match (true) {
                    str_contains($detail, 'SECOND') || str_contains($detail, 'SEGUNDO') || str_contains($detail, 'YELLOW_RED') => EventType::SecondYellow,
                    str_contains($detail, 'RED') || str_contains($detail, 'VERMELHO') => EventType::RedCard,
                    default => EventType::YellowCard,
                },
                'SUBSTITUTION' => EventType::Substitution,
                'VAR' => EventType::Var,
                default => EventType::Comment,
            };

            $text = $this->text(trim(($play['title'] ?? '').' '.implode(' ', array_map(
                fn (array $block) => (string) ($block['text'] ?? ''),
                $play['body']['blocks'] ?? [],
            ))));
            if ($type === EventType::Comment && ! $text) {
                continue;
            }
            // ge writes substitutions as "Sai: X Entra: Y"; the panel's own sentence reads better.
            if ($type === EventType::Substitution) {
                $text = null;
            }

            $period = $this->period($play['period']['id'] ?? null) ?? GameStatus::FirstHalf;
            [$minute, $extra] = $this->minuteFor($period, $this->seconds((string) ($play['moment'] ?? '')));

            $player = $this->person($type === EventType::Substitution ? ($details['comingIn'] ?? null) : ($details['athlete'] ?? null));
            $related = $type === EventType::Substitution ? $this->person($details['leaving'] ?? null) : null;

            $side = match ((string) ($details['team']['id'] ?? '')) {
                $teamIds['home'] => 'home',
                $teamIds['away'] => 'away',
                default => null,
            };
            // An own goal belongs to the scorer's team; the score flips it to the opponent.
            if ($type === EventType::OwnGoal && $player && isset($playerSide[$player->externalId])) {
                $side = $playerSide[$player->externalId];
            }

            $events[] = new EventData(
                externalId: 'p'.$play['id'],
                type: $type,
                period: $period,
                minute: $minute,
                extraMinute: $extra,
                text: $text,
                side: $side,
                player: $player,
                relatedPlayer: $related,
                at: isset($play['createdAt']) ? rescue(fn () => CarbonImmutable::parse($play['createdAt']), null, false) : null,
                key: $type !== EventType::Comment,
            );
        }

        return $events;
    }

    private function person(mixed $data): ?PlayerData
    {
        if (! is_array($data) || empty($data['slug'])) {
            return null;
        }

        return new PlayerData(
            externalId: 'ge:'.$data['slug'],
            name: (string) (($data['popularName'] ?? '') ?: ($data['name'] ?? '?')),
            number: is_numeric($data['shirtNumber'] ?? null) ? (int) $data['shirtNumber'] : null,
        );
    }

    /** "19:20" => 1160 */
    private function seconds(string $moment): int
    {
        return preg_match('/^(\d+):(\d{2})$/', trim($moment), $m) ? (int) $m[1] * 60 + (int) $m[2] : 0;
    }

    private function hex(mixed $color): ?string
    {
        return is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : null;
    }

    /**
     * @param  array<string, mixed>  $statistics
     * @return array{home: array<string, int>, away: array<string, int>}|null
     */
    private function stats(array $statistics): ?array
    {
        $out = [];
        foreach (['home' => 'homeTeam', 'away' => 'awayTeam'] as $side => $key) {
            $s = $statistics[$key] ?? null;
            if (! is_array($s)) {
                return null;
            }

            $n = fn (string $name) => (int) ($s[$name]['total'] ?? 0);
            $onTarget = $n('goalFinish');
            $shots = isset($s['wrongFinish'])
                ? $onTarget + $n('wrongFinish')
                : $onTarget + $n('ballOutFinish') + $n('blockedFinish') + $n('ballOnThePost');

            $out[$side] = array_filter([
                'possession' => isset($s['ballPossession']) ? $n('ballPossession') : null,
                'shots' => $shots,
                'shots_on_target' => $onTarget,
                'corners' => $n('cornerKick'),
                'fouls' => $n('foulMade'),
                'offsides' => $n('offSide'),
            ], fn ($v) => $v !== null);
        }

        if (isset($out['home']['possession'])) {
            $out['home']['possession'] = max(0, min(100, $out['home']['possession']));
            $out['away']['possession'] = 100 - $out['home']['possession'];
        }

        return ['home' => $out['home'], 'away' => $out['away']];
    }
}
