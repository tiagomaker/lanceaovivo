<?php

namespace App\Feeds;

use App\Feeds\Data\MatchListing;
use App\Feeds\Providers\EspnProvider;
use App\Models\Game;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The league table of a match's competition, from ESPN, with the live
 * scores of the round applied on top: "if it ended now" positions.
 */
class Standings
{
    /** ESPN zone notes that come in English. */
    private const NOTE_LABELS = [
        'Relegation' => 'Rebaixamento',
        'Relegation Playoff' => 'Repescagem de rebaixamento',
        'Promotion' => 'Acesso',
        'Promotion Playoff' => 'Repescagem de acesso',
        'Qualifies for Sudamericana KO Playoffs' => 'Playoffs da Sul-Americana',
    ];

    public function __construct(private readonly EspnProvider $espn) {}

    /** ESPN league slug of the match's competition, when there is a table for it. */
    public static function leagueFor(Game $game): ?string
    {
        $feed = $game->feed;
        $league = $feed?->league;
        if ($league && $feed->provider === 'espn') {
            return $league;
        }

        $name = self::normalize((string) $game->competition);
        if ($name === '') {
            return $league;
        }

        /** @var array<string, list<string>> $aliases */
        $aliases = config('feeds.standings.aliases', []);
        foreach ($aliases as $slug => $names) {
            if (in_array($name, $names, true)) {
                return $slug;
            }
        }

        /** @var array<string, string> $labels */
        $labels = config('feeds.leagues', []);
        foreach ($labels as $slug => $label) {
            if (self::normalize($label) === $name) {
                return $slug;
            }
        }

        return $league;
    }

    /**
     * The table for a match page, with the match's two teams marked.
     *
     * @return array<string, mixed>|null
     */
    public function forGame(Game $game): ?array
    {
        $league = self::leagueFor($game);
        $table = $league ? $this->table($league) : null;
        if (! $table) {
            return null;
        }

        $game->loadMissing('homeTeam', 'awayTeam');
        foreach ($table['groups'] as $g => $group) {
            foreach ($group['rows'] as $r => $row) {
                $side = match (true) {
                    $this->same($game->homeTeam, $row) => 'home',
                    $this->same($game->awayTeam, $row) => 'away',
                    default => null,
                };
                $table['groups'][$g]['rows'][$r]['side'] = $side;
                if ($side) {
                    $table['groups'][$g]['has_match_team'] = true;
                }
            }
        }

        return $table;
    }

    /** @return array<string, mixed>|null */
    public function table(string $league): ?array
    {
        $raw = Cache::remember("standings:{$league}", (int) config('feeds.standings.ttl', 300), fn () => $this->fetch($league));
        if (! $raw || ! $raw['groups']) {
            return null;
        }

        $live = Cache::remember("standings:{$league}:live", (int) config('feeds.standings.live_ttl', 45), fn () => $this->liveMatches($league));

        return $this->project($raw, $live, $league);
    }

    /**
     * Official table from ESPN, one entry per group.
     *
     * @return array{name: string, season: string|null, groups: list<array{name: string|null, rows: list<array<string, mixed>>}>}|null
     */
    private function fetch(string $league): ?array
    {
        try {
            $response = Http::timeout((int) config('feeds.timeout', 10))
                ->retry(2, 300, throw: false)
                ->get(rtrim((string) config('feeds.standings.base_url'), '/')."/{$league}/standings", ['lang' => 'pt', 'region' => 'br']);
        } catch (Throwable) {
            return null;
        }

        $data = $response->successful() ? $response->json() : null;
        if (! is_array($data)) {
            return null;
        }

        $groups = [];
        $single = count($data['children'] ?? []) === 1;
        foreach ($data['children'] ?? [] as $child) {
            $rows = [];
            foreach ($child['standings']['entries'] ?? [] as $entry) {
                $stats = [];
                foreach ($entry['stats'] ?? [] as $stat) {
                    $stats[$stat['name'] ?? ''] = $stat['value'] ?? null;
                }

                $team = $entry['team'] ?? [];
                $note = $entry['note'] ?? null;
                $rows[] = [
                    'team_id' => (string) ($team['id'] ?? ''),
                    'name' => (string) ($team['displayName'] ?? $team['name'] ?? '?'),
                    'short_name' => (string) ($team['abbreviation'] ?? mb_strtoupper(mb_substr((string) ($team['displayName'] ?? '?'), 0, 3))),
                    'logo' => $team['logos'][0]['href'] ?? null,
                    'rank' => (int) ($stats['rank'] ?? 0),
                    'played' => (int) ($stats['gamesPlayed'] ?? 0),
                    'wins' => (int) ($stats['wins'] ?? 0),
                    'draws' => (int) ($stats['ties'] ?? 0),
                    'losses' => (int) ($stats['losses'] ?? 0),
                    'goals_for' => (int) ($stats['pointsFor'] ?? 0),
                    'goals_against' => (int) ($stats['pointsAgainst'] ?? 0),
                    'points' => (int) ($stats['points'] ?? 0),
                    'zone' => is_array($note) && ! empty($note['description']) ? [
                        'label' => self::NOTE_LABELS[$note['description']] ?? $note['description'],
                        'color' => '#'.ltrim((string) ($note['color'] ?? '94a3b8'), '#'),
                    ] : null,
                ];
            }

            if ($rows) {
                usort($rows, fn (array $a, array $b) => $a['rank'] <=> $b['rank']);
                $groups[] = ['name' => $single ? null : ($child['name'] ?? null), 'rows' => $rows];
            }
        }

        return [
            'name' => (string) ($data['name'] ?? config('feeds.leagues', [])[$league] ?? ''),
            'season' => isset($data['season']['displayName']) ? (string) $data['season']['displayName'] : null,
            'groups' => $groups,
        ];
    }

    /**
     * Matches of the league being played right now, as plain arrays: the
     * cache refuses to unserialize objects.
     *
     * @return list<array<string, mixed>>
     */
    private function liveMatches(string $league): array
    {
        try {
            $today = CarbonImmutable::now((string) config('lanceaovivo.timezone', 'America/Sao_Paulo'))->startOfDay();
            $matches = $this->espn->matches($league, $today);
        } catch (Throwable) {
            return [];
        }

        $live = array_filter($matches, fn (MatchListing $m) => $m->state === 'in');

        return array_values(array_map(fn (MatchListing $m) => $m->toArray(), $live));
    }

    /**
     * Applies live scores to the official table and moves the teams that are playing.
     *
     * @param  array{name: string, season: string|null, groups: list<array{name: string|null, rows: list<array<string, mixed>>}>}  $raw
     * @param  list<array<string, mixed>>  $live
     * @return array<string, mixed>
     */
    private function project(array $raw, array $live, string $league): array
    {
        $scores = [];
        foreach ($live as $match) {
            [$home, $away] = [(int) $match['home']['score'], (int) $match['away']['score']];
            $clock = (string) $match['status_label'];
            $scores[$match['home']['id']] = ['for' => $home, 'against' => $away, 'opponent' => $match['away']['short_name'], 'clock' => $clock, 'home' => true];
            $scores[$match['away']['id']] = ['for' => $away, 'against' => $home, 'opponent' => $match['home']['short_name'], 'clock' => $clock, 'home' => false];
        }

        $zones = config('feeds.standings.zones', [])[$league] ?? [];
        $winsFirst = str_starts_with($league, 'bra.');
        $anyLive = false;
        $groups = [];

        foreach ($raw['groups'] as $group) {
            $rows = [];
            foreach ($group['rows'] as $row) {
                $row['official_rank'] = $row['rank'];
                $row['live'] = null;
                $score = $scores[$row['team_id']] ?? null;
                if ($score) {
                    $anyLive = true;
                    $won = $score['for'] > $score['against'];
                    $drew = $score['for'] === $score['against'];
                    $row['played']++;
                    $row['wins'] += $won ? 1 : 0;
                    $row['draws'] += $drew ? 1 : 0;
                    $row['losses'] += ! $won && ! $drew ? 1 : 0;
                    $row['goals_for'] += $score['for'];
                    $row['goals_against'] += $score['against'];
                    $row['points'] += $won ? 3 : ($drew ? 1 : 0);
                    $row['live'] = [...$score, 'result' => $won ? 'win' : ($drew ? 'draw' : 'loss')];
                }
                $row['goal_diff'] = $row['goals_for'] - $row['goals_against'];
                $rows[] = $row;
            }

            $idle = array_values(array_filter($rows, fn (array $row) => ! $row['live']));

            usort($rows, fn (array $a, array $b) => [$b['points'], $winsFirst ? $b['wins'] : 0, $b['goal_diff'], $b['goals_for'], $a['official_rank']]
                <=> [$a['points'], $winsFirst ? $a['wins'] : 0, $a['goal_diff'], $a['goals_for'], $b['official_rank']]);

            // Teams that are not playing keep the official order among themselves: it
            // uses tie-breaks the table does not have, such as head-to-head.
            foreach ($rows as $i => $row) {
                $rows[$i] = $row['live'] ? $row : array_shift($idle);
            }

            foreach ($rows as $i => $row) {
                $rows[$i]['rank'] = $i + 1;
                $rows[$i]['change'] = $row['official_rank'] - ($i + 1);
                foreach ($zones as [$from, $to, $label, $color]) {
                    if ($i + 1 >= $from && $i + 1 <= $to) {
                        $rows[$i]['zone'] = ['label' => $label, 'color' => $color];
                    }
                }
            }

            $groups[] = ['name' => $group['name'], 'rows' => $rows, 'has_match_team' => false];
        }

        $legend = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['zone']) {
                    $legend[$row['zone']['label']] = $row['zone'];
                }
            }
        }

        return [
            'league' => $league,
            'name' => $raw['name'],
            'season' => $raw['season'],
            'live' => $anyLive,
            'groups' => $groups,
            'zones' => array_values($legend),
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /** @param  array<string, mixed>  $row */
    private function same(Team $team, array $row): bool
    {
        if ($team->external_id !== null && $team->external_id === $row['team_id']) {
            return true;
        }

        $name = self::normalize($team->name);

        return $name !== '' && in_array($name, [self::normalize($row['name']), self::normalize($row['short_name'])], true);
    }

    private static function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }
}
