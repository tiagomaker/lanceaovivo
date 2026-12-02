<?php

namespace App\Feeds\Providers;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\Position;
use App\Feeds\Data\EventData;
use App\Feeds\Data\FeedReference;
use App\Feeds\Data\LineupData;
use App\Feeds\Data\MatchSnapshot;
use App\Feeds\Data\PlayerData;
use App\Feeds\Data\TeamData;
use App\Feeds\FeedException;
use App\Feeds\Support\EmbeddedJson;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Terra "ao vivo" pages (terra.com.br/esportes/futebol/.../ao-vivo/{slug}/{id}/).
 *
 * The page itself carries the scoreboard and the whole minute-by-minute
 * narration, typed by CSS class (goal, card, substitution). Lineups, stats,
 * referee and round come from the musa API the page calls, keyed by the data
 * supplier's match id: found in the page's live ticker (window.feedLive) or,
 * for a match not in the ticker, by asking the API for the two clubs' fixtures.
 * Without that id the match still imports, with score, period and narration.
 */
class TerraProvider extends PageProvider
{
    private const API = 'https://p1-cloud.trrsf.com/api/musa-api';

    /** Narration cards by `data-game-time-id`, in the order Terra uses. */
    private const PHASES = [
        1 => GameStatus::Scheduled,
        2 => GameStatus::FirstHalf,
        3 => GameStatus::HalfTime,
        4 => GameStatus::SecondHalf,
        5 => GameStatus::Finished,
    ];

    /** Musa statistic ids → the app's stat keys. */
    private const STATS = [
        '38' => 'possession',
        '40' => 'shots',
        '2' => 'shots_on_target',
        '6' => 'corners',
        '7' => 'fouls',
    ];

    public function key(): string
    {
        return 'terra';
    }

    protected function label(): string
    {
        return 'Terra';
    }

    public function resolveUrl(string $url): ?FeedReference
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        // www.terra.com.br/esportes/futebol/.../ao-vivo/newcastle-x-manchester-united/98260/
        if (! str_ends_with($host, 'terra.com.br') || ! preg_match('~/ao-vivo/[^/]+/(\d+)/?$~', $path, $m)) {
            return null;
        }

        return new FeedReference($this->key(), 'terra-'.$m[1], null, strtok($url, '?#') ?: $url);
    }

    public function fetch(string $externalId, ?string $league = null, ?string $url = null): MatchSnapshot
    {
        $html = $this->page($url);
        $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

        $board = $doc->querySelector('.live__content__scoreboard');
        $homeId = $doc->querySelector('.live__content__scoreboard__team--home [data-musa-id]')?->getAttribute('data-musa-id');
        $awayId = $doc->querySelector('.live__content__scoreboard__team--away [data-musa-id]')?->getAttribute('data-musa-id');
        if (! $board || ! $homeId || ! $awayId) {
            throw new FeedException('Não encontrei os dados do jogo nessa página do Terra. Confira se é a página "ao vivo" da partida.');
        }

        $liveId = (string) preg_replace('/\D/', '', $externalId);
        $ticker = $this->tickerEntry($html, $liveId);
        [$venue, $date, $time] = $this->generalInfo($this->textOf($board->querySelector('.live__content__scoreboard__match-info__general-info')));

        $providerId = isset($ticker['PROVIDER_EVENT_ID']) ? (string) $ticker['PROVIDER_EVENT_ID'] : $this->findProviderId($homeId, $awayId, $date);
        $api = $providerId ? $this->apiMatch($providerId) : null;

        $sides = ['home' => $homeId, 'away' => $awayId];
        $teams = [];
        $squads = [];
        foreach ($sides as $side => $teamId) {
            $squads[$side] = $this->teamSquad($api, $teamId);
            $teams[$side] = $this->team($doc, $side, $teamId, $api, $ticker, $squads[$side]['players']);
        }

        $status = $this->status(
            $this->textOf($doc->querySelector('.js-match-timing')),
            $ticker['GAME_INFO']['GAME_TIME']['ID'] ?? $this->latestCard($doc),
        );
        $started = $status !== null && $status !== GameStatus::Scheduled;
        $events = $this->events($doc, $teams, $squads);

        $kickoff = is_array($api) && preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{1,2}:\d{2})/', (string) ($api['date'] ?? ''), $m)
            ? $this->localKickoff($m[1], $m[2])
            : $this->localKickoff($date, $time);

        return new MatchSnapshot(
            externalId: $externalId,
            home: $teams['home'],
            away: $teams['away'],
            status: $status,
            kickoffAt: $kickoff,
            minute: $status?->isRunning() ? $this->currentMinute($doc, $status) : null,
            homeScore: $started ? $this->score($doc, 'home') : null,
            awayScore: $started ? $this->score($doc, 'away') : null,
            competition: $this->text($api['championship']['name'] ?? null) ?? $this->textOf($board->querySelector('.live__content__scoreboard__title')),
            round: is_numeric($api['round'] ?? null) ? 'Rodada '.$api['round'] : null,
            venue: $this->text($api['venue']['name'] ?? null) ?? $venue,
            referee: $this->referee($api),
            events: $events,
            lineups: ['home' => $squads['home']['lineup'], 'away' => $squads['away']['lineup']],
            stats: $this->stats($api, $sides),
            publicUrl: $url,
        );
    }

    /**
     * This match in the page's live ticker, which names the supplier's id.
     *
     * @return array<string, mixed>|null
     */
    private function tickerEntry(string $html, string $liveId): ?array
    {
        $start = strpos($html, 'window.feedLive');
        $feed = $start === false ? null : EmbeddedJson::valueAt($html, $start);

        foreach ((array) ($feed['LIVE']['GROUPS']['GROUP'] ?? []) as $group) {
            foreach ((array) (is_array($group) ? ($group['CONTENT']['EVENT'] ?? []) : []) as $event) {
                if (is_array($event) && (string) ($event['ID'] ?? '') === $liveId) {
                    return $event;
                }
            }
        }

        return null;
    }

    /**
     * "St. James' Park | 02/12/2026 17h15" → venue, Y-m-d date, time.
     *
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private function generalInfo(?string $info): array
    {
        $venue = null;
        $date = null;
        $time = null;
        foreach (array_map('trim', explode('|', (string) $info)) as $part) {
            if (preg_match('~(\d{2})/(\d{2})/(\d{4})(?:\s+(\d{1,2}h\d{0,2}))?~', $part, $m)) {
                $date = "{$m[3]}-{$m[2]}-{$m[1]}";
                $time = $m[4] ?? null;
            } elseif ($part !== '' && $venue === null) {
                $venue = $part;
            }
        }

        return [$venue, $date, $time];
    }

    /** A match outside the live ticker: the clubs' fixtures around it hold its id. */
    private function findProviderId(string $homeId, string $awayId, ?string $date): ?string
    {
        $result = $this->api('matches-wrap', ['id' => $homeId, 'id_opponent' => $awayId]);
        if (! is_array($result) || ! $date) {
            return null;
        }

        foreach (['previous', 'next'] as $list) {
            foreach ((array) ($result[$list] ?? []) as $match) {
                if (is_array($match) && str_starts_with((string) ($match['date'] ?? ''), $date) && isset($match['id'])) {
                    return (string) $match['id'];
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function apiMatch(string $providerId): ?array
    {
        $result = $this->api('matches-get', ['full' => 'true', 'id' => $providerId]);
        $match = is_array($result) ? ($result['events'][0] ?? null) : null;

        return is_array($match) ? $match : null;
    }

    /**
     * The musa API's `result`, or null: it only adds detail, so it never fails a sync.
     *
     * @param  array<string, string>  $query
     */
    private function api(string $endpoint, array $query): mixed
    {
        try {
            $response = Http::timeout((int) config('feeds.timeout', 10))
                ->acceptJson()
                ->withUserAgent('Mozilla/5.0 (compatible; LanceAoVivo/1.0)')
                ->retry(2, 500, throw: false)
                ->get(self::API.'/'.$endpoint, ['lang' => 'pt-BR', 'type' => 'json', ...$query]);
        } catch (Throwable) {
            return null;
        }

        return $response->successful() ? $response->json('root.result') : null;
    }

    /**
     * @param  array<string, mixed>|null  $api
     * @return array{players: list<PlayerData>, lineup: LineupData|null}
     */
    private function teamSquad(?array $api, string $teamId): array
    {
        $profiles = [];
        foreach ((array) ($api['squads'] ?? []) as $squad) {
            if (is_array($squad) && (string) ($squad['id_team'] ?? '') === $teamId) {
                $profiles = (array) ($squad['profiles'] ?? []);
            }
        }
        usort($profiles, fn ($a, $b) => (int) ($a['show_order'] ?? 99) <=> (int) ($b['show_order'] ?? 99));

        $players = [];
        $starters = [];
        $bench = [];
        foreach ($profiles as $profile) {
            if (! is_array($profile) || ! isset($profile['id'], $profile['name'])) {
                continue;
            }

            $player = new PlayerData(
                externalId: 'terra:'.$profile['id'],
                name: (string) $profile['name'],
                number: is_numeric($profile['number'] ?? null) ? (int) $profile['number'] : null,
                position: $this->terraPosition((string) ($profile['name_position'] ?? '')),
            );
            $players[] = $player;

            // F: in the starting eleven; R: on the bench.
            if (($profile['status'] ?? null) === 'F') {
                $starters[] = $player->externalId;
            } else {
                $bench[] = $player->externalId;
            }
        }

        return [
            'players' => $players,
            'lineup' => count($starters) === 11 ? new LineupData(null, $starters, $bench) : null,
        ];
    }

    /**
     * @param  'home'|'away'  $side
     * @param  array<string, mixed>|null  $api
     * @param  array<string, mixed>|null  $ticker
     * @param  list<PlayerData>  $players
     */
    private function team(HTMLDocument $doc, string $side, string $teamId, ?array $api, ?array $ticker, array $players): TeamData
    {
        $competitor = null;
        foreach ((array) ($api['competitors'] ?? []) as $c) {
            if (is_array($c) && (string) ($c['id_profile'] ?? '') === $teamId) {
                $competitor = $c;
            }
        }

        $tickerTeam = null;
        foreach ((array) ($ticker['TEAMS']['TEAM'] ?? []) as $t) {
            if (is_array($t) && (int) ($t['HOME'] ?? -1) === ($side === 'home' ? 1 : 0)) {
                $tickerTeam = $t;
            }
        }

        $name = $this->text($competitor['name_competitor'] ?? null)
            ?? $this->textOf($doc->querySelector(".live__content__scoreboard__team--{$side} h4"))
            ?? '?';
        $short = $this->text($competitor['acronym'] ?? null)
            ?? $this->text($tickerTeam['SHORT_NAME_PT'] ?? null)
            ?? Str::upper(Str::substr(Str::ascii($name), 0, 3));
        $logo = $this->text($competitor['url_picture'] ?? null)
            ?? $doc->querySelector(".img-shield-{$side}")?->getAttribute('src');

        return new TeamData(
            externalId: 'terra:'.$teamId,
            name: $name,
            shortName: mb_strtoupper(mb_substr($short, 0, 4)),
            logoUrl: $logo ? (string) preg_replace('~^(https?:)?//~', 'https://', $logo) : null,
            players: $players,
        );
    }

    /** The newest narration card's period id: how far the match got when nothing else says. */
    private function latestCard(HTMLDocument $doc): ?int
    {
        $latest = null;
        foreach ($doc->querySelectorAll('.live__content__narration__expandable-card[data-game-time-id]') as $card) {
            $id = (int) $card->getAttribute('data-game-time-id');
            $latest = $id > 1 && $card->querySelector('.comment[data-id]') ? max($latest ?? 0, $id) : $latest;
        }

        return $latest;
    }

    /** The label under the score ("1º tempo", "Intervalo"...), or else a period id (ticker or narration). */
    private function status(?string $label, mixed $gameTimeId): ?GameStatus
    {
        $label = mb_strtolower((string) $label);
        $half = preg_match('/\b([12])\s*[ºo°]?\s*t(empo)?\b/u', $label, $m) ? (int) $m[1] : null;

        return match (true) {
            (bool) preg_match('/encerrad|fim de jogo|final/u', $label) => GameStatus::Finished,
            (bool) preg_match('/interv|fim do 1/u', $label) => GameStatus::HalfTime,
            $half === 2, (bool) preg_match('/segundo tempo|prorroga|p[êe]nalti/u', $label) => GameStatus::SecondHalf,
            $half === 1, str_contains($label, 'primeiro tempo') => GameStatus::FirstHalf,
            is_numeric($gameTimeId) => self::PHASES[(int) $gameTimeId] ?? GameStatus::SecondHalf,
            (bool) preg_match('/pr[ée]-jogo|aguard|em breve/u', $label) => GameStatus::Scheduled,
            default => null,
        };
    }

    /**
     * Where a narration card sits: its period and the minute its clock starts from.
     * Ids above 5 are extra time and penalties, kept in the second half after 90'.
     *
     * @return array{0: GameStatus, 1: int}
     */
    private function phase(Element $card): array
    {
        $id = (int) $card->getAttribute('data-game-time-id');

        return match (true) {
            isset(self::PHASES[$id]) => [self::PHASES[$id], self::PHASES[$id]->baseMinute()],
            default => [GameStatus::SecondHalf, 90],
        };
    }

    /** The newest minute in the card of the period being played. */
    private function currentMinute(HTMLDocument $doc, GameStatus $status): ?int
    {
        foreach ($doc->querySelectorAll('.live__content__narration__expandable-card[data-game-time-id]') as $card) {
            [$period, $base] = $this->phase($card);
            if ($period !== $status) {
                continue;
            }

            $latest = null;
            foreach ($card->querySelectorAll('.live__content__narration__timeline-item[data-time]') as $item) {
                $latest = max($latest ?? 0, (int) $item->getAttribute('data-time'));
            }

            return $latest === null ? null : $base + $latest;
        }

        return null;
    }

    /**
     * Every narration line, typed by its card class. Goals, cards and subs are
     * main lances; the rest is narration.
     *
     * @param  array{home: TeamData, away: TeamData}  $teams
     * @param  array{home: array{players: list<PlayerData>, lineup: LineupData|null}, away: array{players: list<PlayerData>, lineup: LineupData|null}}  $squads
     * @return list<EventData>
     */
    private function events(HTMLDocument $doc, array $teams, array $squads): array
    {
        $names = [];
        foreach (['home', 'away'] as $side) {
            $names[$side] = array_values(array_filter([
                $this->normalize($teams[$side]->name),
                $this->normalize($this->textOf($doc->querySelector(".live__content__scoreboard__team--{$side} h4"))),
            ]));
        }

        $events = [];
        foreach ($doc->querySelectorAll('.live__content__narration__expandable-card[data-game-time-id]') as $card) {
            [$period, $base] = $this->phase($card);

            foreach ($card->querySelectorAll('.live__content__narration__timeline-item') as $item) {
                $minute = $this->minuteIn($period, $base, (int) $item->getAttribute('data-time'));

                foreach ($item->querySelectorAll('.comment[data-id]') as $comment) {
                    if ($event = $this->event($comment, $period, $minute, $names, $squads)) {
                        $events[] = $event;
                    }
                }
            }
        }

        return $events;
    }

    /**
     * @param  array{0: int, 1: int|null}  $minute
     * @param  array{home: list<string>, away: list<string>}  $names
     * @param  array{home: array{players: list<PlayerData>, lineup: LineupData|null}, away: array{players: list<PlayerData>, lineup: LineupData|null}}  $squads
     */
    private function event(Element $comment, GameStatus $period, array $minute, array $names, array $squads): ?EventData
    {
        $id = 't'.$comment->getAttribute('data-id');
        $classes = $comment->classList;
        $teamSide = fn (?string $team) => $this->sideByName($team, $names);
        $make = fn (EventType $type, ?string $text, ?string $side, ?PlayerData $player = null, ?PlayerData $related = null, bool $key = true) => new EventData(
            externalId: $id,
            type: $type,
            period: $period,
            minute: $minute[0],
            extraMinute: $minute[1],
            text: $this->text($text),
            side: in_array($side, ['home', 'away'], true) ? $side : null,
            player: $player,
            relatedPlayer: $related,
            key: $key,
        );

        if ($classes->contains('goal-wrapper')) {
            $text = $this->textOf($comment->querySelector('.goal__text'));
            $type = match (true) {
                $comment->querySelector('.icon-futbol-own-goal') !== null => EventType::OwnGoal,
                (bool) preg_match('/p[êe]nalti/iu', (string) $text) => EventType::PenaltyGoal,
                default => EventType::Goal,
            };
            $name = $this->textOf($comment->querySelector('.goal__player__name'));
            $side = $teamSide($this->textOf($comment->querySelector('.goal__player__team')));
            [$player, $playerSide] = $this->player($name, $side, $squads);

            // An own goal belongs to the player's own club, like everywhere else in the app.
            return $make($type, $text, $type === EventType::OwnGoal ? ($playerSide ?? $side) : ($side ?? $playerSide), $player);
        }

        foreach (['yellow', 'red'] as $color) {
            if ($classes->contains("card-{$color}")) {
                $text = $this->textOf($comment->querySelector(".card-{$color}__text"));
                $type = match (true) {
                    $color === 'yellow' => EventType::YellowCard,
                    (bool) preg_match('/segundo (cart[ãa]o )?amarelo/iu', (string) $text) => EventType::SecondYellow,
                    default => EventType::RedCard,
                };
                $side = $teamSide($this->textOf($comment->querySelector(".card-{$color}__team")));
                [$player, $playerSide] = $this->player($this->textOf($comment->querySelector(".card-{$color}__player")), $side, $squads);

                return $make($type, $text, $side ?? $playerSide, $player);
            }
        }

        if ($classes->contains('substitution')) {
            [$in, $inSide] = $this->player($this->textOf($comment->querySelector('.substitution__player-in__info__name')), null, $squads);
            [$out, $outSide] = $this->player($this->textOf($comment->querySelector('.substitution__player-out__info__name')), null, $squads);
            $side = $inSide ?? $outSide;

            // Without the squads the club is unknown; keep the names in the text.
            $text = $side === null && ($in || $out)
                ? 'Substituição: entra '.($in->name ?? '?').', sai '.($out->name ?? '?').'.'
                : null;

            return $make(EventType::Substitution, $text, $side, $side ? $in : null, $side ? $out : null);
        }

        $text = $this->textOf($comment->querySelector('.comment-line'));

        return $text ? $make(EventType::Comment, $text, null, key: false) : null;
    }

    /**
     * A name from the narration, matched against the squads when there are any.
     *
     * @param  'home'|'away'|null  $side
     * @param  array{home: array{players: list<PlayerData>, lineup: LineupData|null}, away: array{players: list<PlayerData>, lineup: LineupData|null}}  $squads
     * @return array{0: PlayerData|null, 1: 'home'|'away'|null}
     */
    private function player(?string $name, ?string $side, array $squads): array
    {
        if (! $name) {
            return [null, null];
        }

        $wanted = $this->normalize($name);
        foreach ($side ? [$side] : ['home', 'away'] as $s) {
            foreach ($squads[$s]['players'] as $player) {
                if ($this->normalize($player->name) === $wanted) {
                    return [$player, $s];
                }
            }
        }

        return [new PlayerData('terra:n:'.substr(md5($wanted), 0, 16), $name), null];
    }

    /**
     * @param  array{home: list<string>, away: list<string>}  $names
     * @return 'home'|'away'|null
     */
    private function sideByName(?string $team, array $names): ?string
    {
        $team = $this->normalize($team);
        if ($team === '') {
            return null;
        }

        foreach (['home', 'away'] as $side) {
            foreach ($names[$side] as $name) {
                if ($name === $team || str_contains($name, $team) || str_contains($team, $name)) {
                    return $side;
                }
            }
        }

        return null;
    }

    /**
     * A marker inside a period ("5'" in the second half is 50'; "48'" in the first is 45+3).
     *
     * @return array{0: int, 1: int|null}
     */
    private function minuteIn(GameStatus $period, int $base, int $played): array
    {
        return match ($period) {
            GameStatus::Scheduled => [0, null],
            GameStatus::HalfTime => [45, null],
            GameStatus::Finished => [90, null],
            default => $played > 45 && $base < 90 ? [$base + 45, min(30, $played - 45)] : [$base + max(1, $played), null],
        };
    }

    /** @param  'home'|'away'  $side */
    private function score(HTMLDocument $doc, string $side): int
    {
        return (int) $this->textOf($doc->querySelector(".js-live-score-{$side}-goals"));
    }

    /** @param  array<string, mixed>|null  $api */
    private function referee(?array $api): ?string
    {
        foreach ((array) ($api['officials'] ?? []) as $official) {
            if (is_array($official) && ($official['is_main'] ?? null) === 'Y') {
                return $this->text($official['name'] ?? null);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $api
     * @param  array{home: string, away: string}  $sides
     * @return array{home: array<string, int>, away: array<string, int>}|null
     */
    private function stats(?array $api, array $sides): ?array
    {
        $stats = [];
        foreach ((array) ($api['statistics'] ?? []) as $team) {
            $side = is_array($team) ? array_search((string) ($team['id_team'] ?? ''), $sides, true) : false;
            if ($side === false) {
                continue;
            }

            foreach ((array) ($team['athletes'][0]['criterias'] ?? []) as $criteria) {
                $key = self::STATS[(string) ($criteria['id'] ?? '')]
                    ?? (str_contains(Str::lower(Str::ascii((string) ($criteria['label'] ?? ''))), 'impediment') ? 'offsides' : null);
                if ($key && is_numeric($criteria['amount'] ?? null)) {
                    $stats[$side][$key] = (int) round((float) $criteria['amount']);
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

    private function terraPosition(string $name): ?Position
    {
        $name = Str::lower(Str::ascii($name));

        return match (true) {
            str_contains($name, 'goleiro') => Position::Goalkeeper,
            str_contains($name, 'zagueiro'), str_contains($name, 'lateral'), str_contains($name, 'defens') => Position::Defender,
            str_contains($name, 'volante'), str_contains($name, 'meia'), str_contains($name, 'meio') => Position::Midfielder,
            str_contains($name, 'atacante'), str_contains($name, 'ponta'), str_contains($name, 'centroavante') => Position::Forward,
            default => null,
        };
    }

    private function textOf(?Element $element): ?string
    {
        return $element ? $this->text($element->textContent) : null;
    }

    private function normalize(?string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii((string) $value)));
    }
}
