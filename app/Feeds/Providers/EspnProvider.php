<?php

namespace App\Feeds\Providers;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\Position;
use App\Feeds\Data\EventData;
use App\Feeds\Data\FeedReference;
use App\Feeds\Data\LineupData;
use App\Feeds\Data\MatchListing;
use App\Feeds\Data\MatchSnapshot;
use App\Feeds\Data\PlayerData;
use App\Feeds\Data\TeamData;
use App\Feeds\FeedException;
use App\Feeds\FeedProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ESPN's public JSON API (the one espn.com.br itself uses). No key needed,
 * Portuguese text with lang=pt, and it covers lineups, key events,
 * play-by-play commentary and team stats for most competitions.
 */
class EspnProvider implements FeedProvider
{
    private const STAT_MAP = [
        'possessionPct' => 'possession',
        'totalShots' => 'shots',
        'shotsOnTarget' => 'shots_on_target',
        'wonCorners' => 'corners',
        'foulsCommitted' => 'fouls',
        'offsides' => 'offsides',
    ];

    public function key(): string
    {
        return 'espn';
    }

    public function matches(string $league, CarbonImmutable $day): array
    {
        $data = $this->get("{$league}/scoreboard", ['dates' => $day->format('Ymd')]);

        $listings = [];
        foreach ($data['events'] ?? [] as $event) {
            $competition = $event['competitions'][0] ?? null;
            if (! $competition) {
                continue;
            }

            $sides = $this->competitorsBySide($competition['competitors'] ?? []);
            if (! $sides) {
                continue;
            }

            $state = $event['status']['type']['state'] ?? 'pre';
            $team = fn (array $c) => [
                'id' => (string) ($c['team']['id'] ?? ''),
                'name' => (string) ($c['team']['displayName'] ?? $c['team']['name'] ?? '?'),
                'short_name' => $this->shortName($c['team'] ?? []),
                'logo' => $c['team']['logo'] ?? ($c['team']['logos'][0]['href'] ?? null),
                'score' => $state === 'pre' ? null : (int) ($c['score'] ?? 0),
            ];

            $listings[] = new MatchListing(
                provider: $this->key(),
                externalId: (string) $event['id'],
                league: $league,
                kickoffAt: CarbonImmutable::parse($event['date']),
                state: in_array($state, ['pre', 'in', 'post'], true) ? $state : 'pre',
                statusLabel: $this->listingLabel($event['status'] ?? []),
                home: $team($sides['home']),
                away: $team($sides['away']),
                venue: $competition['venue']['fullName'] ?? null,
            );
        }

        return $listings;
    }

    /**
     * ESPN leaves some status texts in English even with lang=pt.
     *
     * @param  array<string, mixed>  $status
     */
    private function listingLabel(array $status): string
    {
        $name = (string) ($status['type']['name'] ?? '');

        return match (true) {
            (bool) preg_match('/POSTPONED/', $name) => 'Adiado',
            (bool) preg_match('/CANCEL/', $name) => 'Cancelado',
            (bool) preg_match('/SUSPENDED|ABANDONED/', $name) => 'Suspenso',
            str_contains($name, 'HALFTIME') => 'Intervalo',
            default => match ($status['type']['state'] ?? 'pre') {
                'in' => (string) ($status['displayClock'] ?? 'Ao vivo'),
                'post' => 'Encerrado',
                default => 'Agendado',
            },
        };
    }

    public function resolveUrl(string $url): ?FeedReference
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! str_contains($host, 'espn.')) {
            return null;
        }

        // espn.com.br/futebol/partida/_/jogoId/401841333/... or espn.com/soccer/match/_/gameId/401841333
        if (! preg_match('~(?:jogoId|gameId)[/=](\d+)~i', $url, $m)) {
            return null;
        }

        return new FeedReference($this->key(), $m[1], null, $url);
    }

    public function fetch(string $externalId, ?string $league = null, ?string $url = null): MatchSnapshot
    {
        $data = $this->get(($league ?: 'all').'/summary', ['event' => $externalId]);

        $competition = $data['header']['competitions'][0] ?? null;
        $sides = $competition ? $this->competitorsBySide($competition['competitors'] ?? []) : null;
        if (! $sides) {
            throw new FeedException('A ESPN não devolveu os times desse jogo.');
        }

        $rosters = $this->rosters($data['rosters'] ?? []);
        $teamIds = ['home' => (string) $sides['home']['team']['id'], 'away' => (string) $sides['away']['team']['id']];

        $team = fn (string $side) => new TeamData(
            externalId: 'espn:'.$teamIds[$side],
            name: (string) ($sides[$side]['team']['displayName'] ?? $sides[$side]['team']['name'] ?? '?'),
            shortName: $this->shortName($sides[$side]['team']),
            primaryColor: $this->color($sides[$side]['team']['color'] ?? null),
            secondaryColor: $this->color($sides[$side]['team']['alternateColor'] ?? null),
            logoUrl: $sides[$side]['team']['logos'][0]['href'] ?? ($sides[$side]['team']['logo'] ?? null),
            players: $rosters[$side]['players'] ?? [],
        );

        $state = $competition['status']['type']['state'] ?? 'pre';
        $status = $this->status($competition['status'] ?? []);
        $keyEvents = $data['keyEvents'] ?? [];

        $playerSide = [];
        foreach (['home', 'away'] as $side) {
            foreach ($rosters[$side]['players'] ?? [] as $player) {
                $playerSide[$player->externalId] = $side;
            }
        }

        $events = $this->keyEvents($keyEvents, $teamIds, $playerSide);
        $keyIds = array_values(array_map(fn (array $e) => (string) ($e['id'] ?? ''), $keyEvents));
        $teamNames = ['home' => $team('home')->name, 'away' => $team('away')->name];
        $events = [...$events, ...$this->commentary($data['commentary'] ?? [], $keyIds, $teamIds, $teamNames)];

        $officials = $data['gameInfo']['officials'] ?? [];
        $league = $data['header']['league']['slug'] ?? $league;

        return new MatchSnapshot(
            externalId: $externalId,
            home: $team('home'),
            away: $team('away'),
            status: $status,
            kickoffAt: isset($competition['date']) ? CarbonImmutable::parse($competition['date']) : null,
            periodStartedAt: $this->periodStartedAt($status, $keyEvents),
            minute: $this->clockMinute($competition['status']['displayClock'] ?? null),
            homeScore: $state === 'pre' ? null : (int) ($sides['home']['score'] ?? 0),
            awayScore: $state === 'pre' ? null : (int) ($sides['away']['score'] ?? 0),
            league: $league,
            competition: $league === 'fifa.intercontinental_cup'
                ? config('feeds.leagues')[$league]
                : ($data['header']['league']['name'] ?? null),
            round: null,
            venue: $data['gameInfo']['venue']['fullName'] ?? null,
            referee: $officials[0]['displayName'] ?? ($officials[0]['fullName'] ?? null),
            events: $events,
            lineups: ['home' => $rosters['home']['lineup'] ?? null, 'away' => $rosters['away']['lineup'] ?? null],
            stats: $this->stats($data['boxscore']['teams'] ?? []),
            publicUrl: "https://www.espn.com.br/futebol/partida/_/jogoId/{$externalId}",
        );
    }

    public function squad(string $teamExternalId, ?string $league = null): array
    {
        // The roster endpoint, unlike the match one, needs the real competition.
        if (! $league || $league === 'all') {
            return [];
        }

        $id = str_replace('espn:', '', $teamExternalId);
        $data = $this->get("{$league}/teams/{$id}/roster", []);

        $players = [];
        foreach ($data['athletes'] ?? [] as $athlete) {
            if (isset($athlete['id'])) {
                $players[] = new PlayerData(
                    externalId: 'espn:'.$athlete['id'],
                    name: (string) ($athlete['displayName'] ?? $athlete['fullName'] ?? '?'),
                    number: isset($athlete['jersey']) && is_numeric($athlete['jersey']) ? (int) $athlete['jersey'] : null,
                    position: $this->position((string) ($athlete['position']['name'] ?? '')),
                );
            }
        }

        return $players;
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        $base = rtrim((string) config('feeds.providers.espn.base_url'), '/');

        try {
            $response = Http::timeout((int) config('feeds.timeout', 10))
                ->acceptJson()
                ->withUserAgent('LanceAoVivo/1.0')
                ->retry(2, 500, throw: false)
                ->get("{$base}/{$path}", [...$query, 'lang' => 'pt', 'region' => 'br']);
        } catch (ConnectionException) {
            throw new FeedException('Não foi possível falar com a ESPN agora.');
        }

        if (! $response->successful()) {
            throw new FeedException("A ESPN respondeu com erro {$response->status()}. Confira o link ou o campeonato.");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new FeedException('A ESPN devolveu uma resposta inesperada.');
        }

        return $json;
    }

    /**
     * @param  list<array<string, mixed>>  $competitors
     * @return array{home: array<string, mixed>, away: array<string, mixed>}|null
     */
    private function competitorsBySide(array $competitors): ?array
    {
        $sides = [];
        foreach ($competitors as $competitor) {
            if (in_array($competitor['homeAway'] ?? null, ['home', 'away'], true) && isset($competitor['team']['id'])) {
                $sides[$competitor['homeAway']] = $competitor;
            }
        }

        return isset($sides['home'], $sides['away']) ? $sides : null;
    }

    /** @param  array<string, mixed>  $team */
    private function shortName(array $team): string
    {
        $short = (string) ($team['abbreviation'] ?? '');
        if ($short === '') {
            $short = (string) ($team['shortDisplayName'] ?? $team['displayName'] ?? '???');
        }

        return mb_strtoupper(mb_substr($short, 0, 4));
    }

    private function color(mixed $hex): ?string
    {
        return is_string($hex) && preg_match('/^[0-9a-f]{6}$/i', $hex) ? '#'.strtolower($hex) : null;
    }

    /** @param  array<string, mixed>  $status */
    private function status(array $status): ?GameStatus
    {
        $name = (string) ($status['type']['name'] ?? '');
        $period = (int) ($status['period'] ?? 0);

        if (preg_match('/POSTPONED|CANCELED|CANCELLED|SUSPENDED|ABANDONED|DELAYED/', $name)) {
            return null;
        }

        return match ($status['type']['state'] ?? null) {
            'pre' => GameStatus::Scheduled,
            'post' => GameStatus::Finished,
            'in' => match (true) {
                str_contains($name, 'HALFTIME') => GameStatus::HalfTime,
                $period <= 1 && ! str_contains($name, 'SECOND') => GameStatus::FirstHalf,
                default => GameStatus::SecondHalf,
            },
            default => null,
        };
    }

    /** @param  list<array<string, mixed>>  $keyEvents */
    private function periodStartedAt(?GameStatus $status, array $keyEvents): ?CarbonImmutable
    {
        $marker = match ($status) {
            GameStatus::FirstHalf => 'kickoff',
            GameStatus::SecondHalf => 'start-2nd-half',
            default => null,
        };

        if (! $marker) {
            return null;
        }

        foreach (array_reverse($keyEvents) as $event) {
            if (($event['type']['type'] ?? null) === $marker && ! empty($event['wallclock'])) {
                try {
                    return CarbonImmutable::parse($event['wallclock']);
                } catch (Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    private function clockMinute(mixed $display): ?int
    {
        [$minute, $extra] = $this->parseClock(is_string($display) ? $display : '');

        return $minute === null ? null : $minute + ($extra ?? 0);
    }

    /** @return array{0: int|null, 1: int|null} "45'+3'" => [45, 3] */
    private function parseClock(string $display): array
    {
        if (! preg_match("/(\d+)\s*'?(?:\s*\+\s*(\d+))?/", $display, $m)) {
            return [null, null];
        }

        return [min(130, (int) $m[1]), isset($m[2]) ? min(30, (int) $m[2]) : null];
    }

    private function period(mixed $number): GameStatus
    {
        return (int) $number >= 2 ? GameStatus::SecondHalf : GameStatus::FirstHalf;
    }

    /**
     * @param  list<array<string, mixed>>  $rosters
     * @return array<string, array{players: list<PlayerData>, lineup: LineupData|null}>
     */
    private function rosters(array $rosters): array
    {
        $out = [];
        foreach ($rosters as $roster) {
            $side = $roster['homeAway'] ?? null;
            if (! in_array($side, ['home', 'away'], true)) {
                continue;
            }

            $players = [];
            $starters = [];
            $bench = [];
            foreach ($roster['roster'] ?? [] as $entry) {
                if (! isset($entry['athlete']['id'])) {
                    continue;
                }

                $player = new PlayerData(
                    externalId: 'espn:'.$entry['athlete']['id'],
                    name: (string) ($entry['athlete']['displayName'] ?? $entry['athlete']['fullName'] ?? '?'),
                    number: isset($entry['jersey']) && is_numeric($entry['jersey']) ? (int) $entry['jersey'] : null,
                    position: $this->position((string) ($entry['position']['name'] ?? '')),
                );
                $players[] = $player;

                if (! empty($entry['starter'])) {
                    $starters[(int) ($entry['formationPlace'] ?? 99) * 100 + count($starters)] = $player->externalId;
                } else {
                    $bench[] = $player->externalId;
                }
            }

            ksort($starters);
            $out[$side] = [
                'players' => $players,
                'lineup' => count($starters) === 11
                    ? new LineupData($roster['formation'] ?? null, array_values($starters), $bench)
                    : null,
            ];
        }

        return $out;
    }

    private function position(string $name): ?Position
    {
        return match (true) {
            str_contains($name, 'Goalkeeper') => Position::Goalkeeper,
            str_contains($name, 'Defender'), str_contains($name, 'Back') => Position::Defender,
            str_contains($name, 'Midfielder') => Position::Midfielder,
            str_contains($name, 'Forward'), str_contains($name, 'Striker'), str_contains($name, 'Winger') => Position::Forward,
            default => null,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $teams
     * @return array{home: array<string, int>, away: array<string, int>}|null
     */
    private function stats(array $teams): ?array
    {
        $stats = [];
        foreach ($teams as $team) {
            $side = $team['homeAway'] ?? null;
            if (! in_array($side, ['home', 'away'], true)) {
                continue;
            }

            foreach ($team['statistics'] ?? [] as $stat) {
                $key = self::STAT_MAP[$stat['name'] ?? ''] ?? null;
                if ($key && is_numeric($stat['displayValue'] ?? null)) {
                    $stats[$side][$key] = (int) round((float) $stat['displayValue']);
                }
            }
        }

        if (! isset($stats['home'], $stats['away'])) {
            return null;
        }

        if (isset($stats['home']['possession'])) {
            $stats['home']['possession'] = max(0, min(100, $stats['home']['possession']));
            $stats['away']['possession'] = 100 - $stats['home']['possession'];
        }

        return ['home' => $stats['home'], 'away' => $stats['away']];
    }

    /**
     * @param  list<array<string, mixed>>  $keyEvents
     * @param  array{home: string, away: string}  $teamIds
     * @param  array<string, 'home'|'away'>  $playerSide
     * @return list<EventData>
     */
    private function keyEvents(array $keyEvents, array $teamIds, array $playerSide): array
    {
        $events = [];
        foreach ($keyEvents as $event) {
            $slug = (string) ($event['type']['type'] ?? '');
            $text = $this->text($event['text'] ?? null);
            $type = $this->eventType($slug, $text, key: true);
            if (! $type || ! isset($event['id'])) {
                continue;
            }

            $period = $this->period($event['period']['number'] ?? 1);
            [$minute, $extra] = $this->parseClock((string) ($event['clock']['displayValue'] ?? ''));
            $minute ??= match ($slug) {
                'start-2nd-half' => 46,
                default => max(1, intdiv((int) ($event['clock']['value'] ?? 0), 60)),
            };

            $participants = array_values(array_filter(array_map(
                fn (array $p) => isset($p['athlete']['id'])
                    ? new PlayerData('espn:'.$p['athlete']['id'], (string) ($p['athlete']['displayName'] ?? '?'))
                    : null,
                $event['participants'] ?? [],
            )));

            $side = $this->side($event['team']['id'] ?? null, $teamIds);
            // An own goal belongs to the scorer's team; the score flips it to the opponent.
            if ($type === EventType::OwnGoal && isset($participants[0], $playerSide[$participants[0]->externalId])) {
                $side = $playerSide[$participants[0]->externalId];
            }

            if ($type === EventType::Whistle) {
                $text ??= match ($slug) {
                    'kickoff' => GameStatus::FirstHalf->whistleText(),
                    'halftime' => GameStatus::HalfTime->whistleText(),
                    'start-2nd-half' => GameStatus::SecondHalf->whistleText(),
                    default => GameStatus::Finished->whistleText(),
                };
            }

            $events[] = new EventData(
                externalId: 'k'.$event['id'],
                type: $type,
                period: $period,
                minute: $minute,
                extraMinute: $extra,
                text: $text,
                side: $side,
                player: $participants[0] ?? null,
                relatedPlayer: $participants[1] ?? null,
                at: isset($event['wallclock']) ? CarbonImmutable::parse($event['wallclock']) : null,
                key: true,
            );
        }

        return $events;
    }

    /**
     * Narration lines. Lances already covered by a key event are skipped, and
     * none of these can change the score: only key events carry goals.
     *
     * @param  list<array<string, mixed>>  $commentary
     * @param  list<string>  $keyIds
     * @param  array{home: string, away: string}  $teamIds
     * @param  array{home: string, away: string}  $teamNames
     * @return list<EventData>
     */
    private function commentary(array $commentary, array $keyIds, array $teamIds, array $teamNames): array
    {
        $events = [];
        $seen = [];
        $period = GameStatus::FirstHalf;

        foreach ($commentary as $entry) {
            $play = $entry['play'] ?? null;
            $text = $this->text($entry['text'] ?? null);

            if ($play && isset($play['period']['number'])) {
                $period = $this->period($play['period']['number']);
            }

            if (! $text || ($play && in_array((string) ($play['id'] ?? ''), $keyIds, true))) {
                continue;
            }

            // The kickoff and half-time whistles already come from the key events.
            if (! $play && preg_match('/^(início|inicio|fim) do (primeiro|segundo) tempo|^(first|second) half (begins|ends)/iu', $text)) {
                continue;
            }

            $slug = (string) ($play['type']['type'] ?? '');
            $type = $this->eventType($slug, $text, key: false) ?? EventType::Comment;
            [$minute, $extra] = $this->parseClock((string) ($entry['time']['displayValue'] ?? ''));

            // One play can have two lines (the foul and the free kick won), so count repeats.
            $base = isset($play['id']) ? 'c'.$play['id'] : 'c'.substr(md5(($entry['time']['displayValue'] ?? '').'|'.$text), 0, 16);
            $seen[$base] = ($seen[$base] ?? 0) + 1;

            $events[] = new EventData(
                externalId: $seen[$base] > 1 ? "{$base}-{$seen[$base]}" : $base,
                type: $type,
                period: $period,
                minute: $minute ?? ($period === GameStatus::SecondHalf ? 46 : 0),
                extraMinute: $extra,
                text: $text,
                // Narration plays name the team but often leave out its id.
                side: $this->side($play['team']['id'] ?? null, $teamIds)
                    ?? (array_search($play['team']['displayName'] ?? null, $teamNames, true) ?: null),
                key: false,
            );
        }

        return $events;
    }

    /**
     * @param  array{home: string, away: string}  $teamIds
     * @return 'home'|'away'|null
     */
    private function side(mixed $teamId, array $teamIds): ?string
    {
        return match ((string) $teamId) {
            $teamIds['home'] => 'home',
            $teamIds['away'] => 'away',
            default => null,
        };
    }

    private function text(mixed $text): ?string
    {
        $text = is_string($text) ? trim(preg_replace('/\s+/u', ' ', $text) ?? '') : '';

        return $text === '' ? null : mb_substr($text, 0, 1000);
    }

    private function eventType(string $slug, ?string $text, bool $key): ?EventType
    {
        $type = match (true) {
            in_array($slug, ['kickoff', 'halftime', 'start-2nd-half', 'end-regular-time', 'full-time', 'end-of-match', 'end-extra-time'], true) => EventType::Whistle,
            $slug === 'penalty---scored' => EventType::PenaltyGoal,
            $slug === 'own-goal' => EventType::OwnGoal,
            str_starts_with($slug, 'goal') => EventType::Goal,
            str_starts_with($slug, 'penalty---') => EventType::PenaltyMissed,
            $slug === 'yellow-card' => EventType::YellowCard,
            str_contains($slug, 'second-yellow'), str_contains($slug, 'yellow-red') => EventType::SecondYellow,
            $slug === 'red-card' => EventType::RedCard,
            $slug === 'substitution' => EventType::Substitution,
            str_starts_with($slug, 'var') => EventType::Var,
            $slug === 'start-delay' => $text && preg_match('/lesão|lesao|injur/iu', $text) ? EventType::Injury : null,
            $slug === 'end-delay' => null,
            $slug === 'shot-on-target' => EventType::Save,
            str_starts_with($slug, 'shot-') => EventType::Chance,
            default => $text ? EventType::Comment : null,
        };

        // Narration lines never carry goals, cards, subs or whistles: those come from key events only.
        if (! $key && $type && ($type->isGoal() || in_array($type, [
            EventType::PenaltyMissed, EventType::YellowCard, EventType::SecondYellow,
            EventType::RedCard, EventType::Substitution, EventType::Whistle,
        ], true))) {
            return EventType::Comment;
        }

        return $type;
    }
}
