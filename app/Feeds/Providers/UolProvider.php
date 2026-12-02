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

/**
 * UOL "placar" pages. Everything sits in `<script id="VUELAND_STATE">`:
 * football-scoreboard (goals, cards, subs, players, lineup),
 * football-scoreboard-timeline (narration) and football-match-{id} (status, score).
 */
class UolProvider extends PageProvider
{
    public function key(): string
    {
        return 'uol';
    }

    protected function label(): string
    {
        return 'UOL';
    }

    public function resolveUrl(string $url): ?FeedReference
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        // placar.uol.com.br/esporte/futebol/brasileirao/2026/11/29/coritiba-x-flamengo.htm
        if (! str_ends_with($host, 'uol.com.br') || ! preg_match('~/[^/]+-x-[^/]+\.html?$~', $path)) {
            return null;
        }

        return new FeedReference($this->key(), $this->idFromUrl($url), null, strtok($url, '?#') ?: $url);
    }

    public function fetch(string $externalId, ?string $league = null, ?string $url = null): MatchSnapshot
    {
        $state = EmbeddedJson::scriptById($this->page($url), 'VUELAND_STATE');
        $board = is_array($state) ? ($state['football-scoreboard'] ?? null) : null;
        $match = is_array($board) ? ($state['football-match-'.($board['matchId'] ?? '')] ?? null) : null;

        if (! is_array($board) || ! is_array($match) || ! isset($board['teams']['home']['id'], $board['teams']['away']['id'])) {
            throw new FeedException('Não encontrei os dados do jogo nessa página do UOL. Confira se é a página do placar da partida.');
        }

        $teamIds = ['home' => (string) $board['teams']['home']['id'], 'away' => (string) $board['teams']['away']['id']];
        $people = is_array($board['players'] ?? null) ? $board['players'] : [];

        $squads = [];
        $playerSide = [];
        foreach (['home', 'away'] as $side) {
            $squads[$side] = $this->squadFrom($board['lineup'][$side] ?? [], $people);
            foreach ($squads[$side]['players'] as $player) {
                $playerSide[$player->externalId] = $side;
            }
        }

        $team = fn (string $side) => new TeamData(
            externalId: 'uol:'.$teamIds[$side],
            name: (string) ($board['teams'][$side]['name'] ?? '?'),
            shortName: mb_strtoupper(mb_substr((string) ($board['teams'][$side]['acronym'] ?? '???'), 0, 4)),
            players: $squads[$side]['players'],
        );

        $status = $this->gameTime($match['status'] ?? null);
        $timeline = $state['football-scoreboard-timeline'] ?? [];
        $started = $status !== null && $status !== GameStatus::Scheduled;
        $latest = $timeline['latestTimePlayInMinutes'] ?? null;

        $referee = null;
        foreach (is_array($board['rawReferees'] ?? null) ? $board['rawReferees'] : [] as $official) {
            if (is_array($official) && ($official['position'] ?? null) === 0) {
                $referee = $official['name'] ?? null;
                break;
            }
        }

        return new MatchSnapshot(
            externalId: $externalId,
            home: $team('home'),
            away: $team('away'),
            status: $status,
            kickoffAt: $this->localKickoff($match['date'] ?? null, $match['hour'] ?? null),
            minute: $status?->isRunning() && is_numeric($latest) ? $status->baseMinute() + (int) $latest + 1 : null,
            homeScore: $started ? (int) ($match['score']['goals']['home'] ?? 0) : null,
            awayScore: $started ? (int) ($match['score']['goals']['away'] ?? 0) : null,
            competition: $match['championship']['name'] ?? null,
            round: is_numeric($match['round'] ?? null) ? 'Rodada '.$match['round'] : null,
            venue: $match['stadium'] ?? null,
            referee: is_string($referee) ? $referee : null,
            events: $this->events($board, $timeline['timeline'] ?? [], $teamIds, $people, $playerSide),
            lineups: ['home' => $squads['home']['lineup'], 'away' => $squads['away']['lineup']],
            stats: null,
            publicUrl: $url,
        );
    }

    /**
     * @param  list<int|string>  $ids
     * @param  array<string, array<string, mixed>>  $people
     * @return array{players: list<PlayerData>, lineup: LineupData|null}
     */
    private function squadFrom(array $ids, array $people): array
    {
        $players = [];
        $starters = [];
        $bench = [];
        foreach ($ids as $id) {
            $player = $this->person($id, $people);
            if (! $player) {
                continue;
            }

            $players[] = $player;
            if (! empty($people[(string) $id]['hasStarted'])) {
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

    /** @param  array<string, array<string, mixed>>  $people */
    private function person(mixed $id, array $people): ?PlayerData
    {
        $data = $people[(string) $id] ?? null;
        if (! is_array($data)) {
            return null;
        }

        return new PlayerData(
            externalId: 'uol:'.$id,
            name: (string) (($data['nickname'] ?? '') ?: ($data['name'] ?? '?')),
            number: is_numeric($data['jerseyNumber'] ?? null) ? (int) $data['jerseyNumber'] : null,
            position: $this->position((string) ($data['position'] ?? '')),
        );
    }

    private function gameTime(?string $value): ?GameStatus
    {
        return match (true) {
            $value === null => null,
            $value === 'pre-game' => GameStatus::Scheduled,
            $value === 'first-half' => GameStatus::FirstHalf,
            str_contains($value, 'break'), $value === 'half-time' => GameStatus::HalfTime,
            $value === 'second-half', str_contains($value, 'extra'), str_contains($value, 'penalt') => GameStatus::SecondHalf,
            $value === 'match-ended', $value === 'finished' => GameStatus::Finished,
            default => null,
        };
    }

    /**
     * Main lances come from the structured goal, card and substitution lists;
     * the timeline adds the narrator's words for them and every other line.
     *
     * @param  array<string, mixed>  $board
     * @param  list<array<string, mixed>>  $timeline
     * @param  array{home: string, away: string}  $teamIds
     * @param  array<string, array<string, mixed>>  $people
     * @param  array<string, 'home'|'away'>  $playerSide
     * @return list<EventData>
     */
    private function events(array $board, array $timeline, array $teamIds, array $people, array $playerSide): array
    {
        $byId = collect($timeline)->keyBy('id');
        $usedLines = [];
        $events = [];

        $side = fn (mixed $teamId) => match ((string) $teamId) {
            $teamIds['home'] => 'home',
            $teamIds['away'] => 'away',
            default => null,
        };
        $at = fn (array $item) => $this->minuteFor($this->gameTime($item['gameTime'] ?? null) ?? GameStatus::FirstHalf, (int) ($item['timeInSeconds'] ?? $item['timePlayInSeconds'] ?? 0));

        foreach ($board['goals'] ?? [] as $goal) {
            $type = ! empty($goal['ownGoal']) ? EventType::OwnGoal : EventType::Goal;
            $player = $this->person($goal['playerId'] ?? null, $people);
            $teamSide = $type === EventType::OwnGoal && $player && isset($playerSide[$player->externalId])
                ? $playerSide[$player->externalId]
                : $side($goal['teamId'] ?? null);

            // The goal shout in the timeline has its own id; pair it by period and time.
            $line = collect($timeline)
                ->filter(fn (array $l) => ($l['narrationType'] ?? null) === 'goal' && ($l['gameTime'] ?? null) === ($goal['gameTime'] ?? null)
                    && abs((int) ($l['timePlayInSeconds'] ?? 0) - (int) ($goal['timeInSeconds'] ?? 0)) <= 120
                    && ! in_array($l['id'] ?? null, $usedLines, true))
                ->sortBy(fn (array $l) => abs((int) ($l['timePlayInSeconds'] ?? 0) - (int) ($goal['timeInSeconds'] ?? 0)))
                ->first();
            if ($line) {
                $usedLines[] = $line['id'];
            }

            $events[] = $this->event('g'.$goal['id'], $type, $goal, $at($goal), $teamSide, $player, null, $line['text'] ?? null);
        }

        foreach ($board['cards'] ?? [] as $card) {
            $kind = strtolower((string) ($card['card'] ?? 'yellow'));
            $type = match (true) {
                str_contains($kind, 'second') || str_contains($kind, 'yellow-red') => EventType::SecondYellow,
                str_contains($kind, 'red') => EventType::RedCard,
                default => EventType::YellowCard,
            };
            $usedLines[] = 'card-'.$card['id'];
            $player = ($card['recipient'] ?? 'player') === 'player' ? $this->person($card['playerId'] ?? null, $people) : null;

            $events[] = $this->event('y'.$card['id'], $type, $card, $at($card), $side($card['teamId'] ?? null), $player, null, $byId->get('card-'.$card['id'])['text'] ?? null);
        }

        foreach ($board['substitutions'] ?? [] as $sub) {
            $usedLines[] = 'sub-'.$sub['id'];
            $events[] = $this->event(
                's'.$sub['id'], EventType::Substitution, $sub, $at($sub), $side($sub['teamId'] ?? null),
                $this->person($sub['players']['in'] ?? null, $people),
                $this->person($sub['players']['out'] ?? null, $people),
                null,
            );
        }

        foreach ($timeline as $line) {
            if (($line['narrationType'] ?? 'narration') !== 'narration' || in_array($line['id'] ?? null, $usedLines, true) || ! isset($line['id'])) {
                continue;
            }

            $text = $this->text($line['text'] ?? null);
            if (! $text) {
                continue;
            }

            $events[] = $this->event('n'.$line['id'], EventType::Comment, $line, $at($line), $side($line['teamId'] ?? null), null, null, $text, key: false);
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{0: int, 1: int|null}  $minute
     * @param  'home'|'away'|null  $side
     */
    private function event(string $id, EventType $type, array $item, array $minute, ?string $side, ?PlayerData $player, ?PlayerData $related, ?string $text, bool $key = true): EventData
    {
        return new EventData(
            externalId: $id,
            type: $type,
            period: $this->gameTime($item['gameTime'] ?? null) ?? GameStatus::FirstHalf,
            minute: $minute[0],
            extraMinute: $minute[1],
            text: $this->text($text),
            side: $side,
            player: $player,
            relatedPlayer: $related,
            key: $key,
        );
    }
}
