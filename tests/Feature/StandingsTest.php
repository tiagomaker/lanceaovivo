<?php

namespace Tests\Feature;

use App\Feeds\Standings;
use App\Models\Game;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StandingsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> live matches on the fake scoreboard */
    private array $live = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();

        Http::fake([
            'site.web.api.espn.com/apis/v2/sports/soccer/bra.1/standings*' => fn () => Http::response($this->table([
                ['1', 'Alvorada FC', 'ALV', 60, 18, 10],
                ['2', 'Porto Sul', 'POR', 58, 18, 8],
                ['3', 'Cidade Nova', 'CNV', 58, 17, 3],
                ['4', 'Vila Rica', 'VRI', 30, 8, 1],
            ])),
            'site.web.api.espn.com/apis/v2/sports/soccer/conmebol.libertadores/standings*' => Http::response(['name' => 'Libertadores', 'children' => [
                ['name' => 'Grupo A', 'standings' => ['entries' => [$this->entry('10', 'Alvorada FC', 'ALV', 1, 9, 5, 4)]]],
                ['name' => 'Grupo B', 'standings' => ['entries' => [$this->entry('20', 'Outro', 'OUT', 1, 7, 2, 4)]]],
            ]]),
            'site.web.api.espn.com/apis/v2/sports/soccer/bra.copa_do_brazil/standings*' => Http::response(['name' => 'Copa', 'children' => []]),
            'site.web.api.espn.com/apis/site/v2/sports/soccer/*/scoreboard*' => fn () => Http::response(['events' => $this->live]),
        ]);
    }

    public function test_the_table_comes_from_espn_with_zones_and_the_match_teams_marked(): void
    {
        $game = $this->game('Porto Sul', 'Vila Rica', 'Brasileirão Série A');

        $table = app(Standings::class)->forGame($game);

        $this->assertSame('bra.1', Standings::leagueFor($game));
        $this->assertFalse($table['live']);
        $this->assertSame(['ALV', 'POR', 'CNV', 'VRI'], array_column($table['groups'][0]['rows'], 'short_name'));
        $this->assertSame([null, 'home', null, 'away'], array_column($table['groups'][0]['rows'], 'side'));
        $this->assertSame(10, $table['groups'][0]['rows'][0]['goal_diff']);
        $this->assertNull($table['groups'][0]['rows'][0]['zone']);
        // Brasileirão has no zones from ESPN: 17th to 20th come from config, so none in a 4-team table.
        $this->assertSame([], $table['zones']);
    }

    public function test_live_scores_move_teams_as_if_the_round_ended_now(): void
    {
        // Porto Sul (58) beats the leader 0-1; Cidade Nova (58) draws.
        $this->live = [
            $this->event('1', 'ALV', 0, '2', 'POR', 1, "67'"),
            $this->event('3', 'CNV', 2, '4', 'VRI', 2, "70'"),
        ];
        $game = $this->game('Alvorada FC', 'Porto Sul', 'Campeonato Brasileiro');
        // A store that really serializes, like production: cached values must be plain data.
        Cache::setDefaultDriver('database');

        app(Standings::class)->forGame($game);
        $rows = app(Standings::class)->forGame($game)['groups'][0]['rows'];
        Http::assertSentCount(2);

        $this->assertSame(['POR', 'ALV', 'CNV', 'VRI'], array_column($rows, 'short_name'));
        $this->assertSame([61, 60, 59, 31], array_column($rows, 'points'));
        $this->assertSame([1, -1, 0, 0], array_column($rows, 'change'));
        $this->assertSame(['for' => 1, 'against' => 0, 'opponent' => 'ALV', 'clock' => "67'", 'home' => false, 'result' => 'win'], $rows[0]['live']);
        $this->assertSame('loss', $rows[1]['live']['result']);
        $this->assertSame(19, $rows[0]['played']);
    }

    public function test_teams_level_on_points_keep_the_official_order_unless_they_are_playing(): void
    {
        // La Liga puts Alvorada first on head-to-head, although Porto Sul has the better goal difference.
        Http::fake(['site.web.api.espn.com/apis/v2/sports/soccer/esp.1/standings*' => Http::response($this->table([
            ['1', 'Alvorada FC', 'ALV', 42, 18, -14],
            ['2', 'Porto Sul', 'POR', 42, 18, -10],
            ['3', 'Cidade Nova', 'CNV', 41, 17, -20],
            ['4', 'Vila Rica', 'VRI', 30, 17, -25],
        ]))]);

        $rows = app(Standings::class)->table('esp.1')['groups'][0]['rows'];
        $this->assertSame(['ALV', 'POR', 'CNV', 'VRI'], array_column($rows, 'short_name'));
        $this->assertSame([0, 0, 0, 0], array_column($rows, 'change'));

        // Cidade Nova draws and joins them on 42: the two that are not playing stay as they were.
        $this->live = [$this->event('3', 'CNV', 0, '4', 'VRI', 0, "30'")];
        Cache::flush();
        $rows = app(Standings::class)->table('esp.1')['groups'][0]['rows'];
        $this->assertSame(['ALV', 'POR', 'CNV', 'VRI'], array_column($rows, 'short_name'));
        $this->assertSame([42, 42, 42, 31], array_column($rows, 'points'));
    }

    public function test_the_match_page_loads_the_table_after_the_page(): void
    {
        $game = $this->game('Alvorada FC', 'Porto Sul', 'Brasileirão Série A');

        $this->get($game->publicUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('standings')
                ->loadDeferredProps('standings', fn (Assert $reload) => $reload
                    ->where('standings.league', 'bra.1')
                    ->where('standings.groups.0.rows.0.side', 'home')));
    }

    public function test_group_competitions_mark_the_group_and_cups_have_no_table(): void
    {
        $libertadores = app(Standings::class)->forGame($this->game('Alvorada FC', 'Rival', 'Copa Libertadores'));
        $this->assertSame(['Grupo A', 'Grupo B'], array_column($libertadores['groups'], 'name'));
        $this->assertSame([true, false], array_column($libertadores['groups'], 'has_match_team'));

        $this->assertNull(app(Standings::class)->forGame($this->game('A', 'B', 'Copa do Brasil')));
        $this->assertNull(app(Standings::class)->forGame($this->game('A', 'B', 'Amistoso da Vila')));
    }

    private function game(string $home, string $away, string $competition): Game
    {
        return Game::factory()
            ->for(Team::factory()->state(['name' => $home]), 'homeTeam')
            ->for(Team::factory()->state(['name' => $away]), 'awayTeam')
            ->create(['competition' => $competition]);
    }

    /** @param  list<array{string, string, string, int, int, int}>  $teams  id, name, abbreviation, points, played, goal difference */
    private function table(array $teams): array
    {
        $entries = [];
        foreach ($teams as $rank => [$id, $name, $abbr, $points, $played, $diff]) {
            $entries[] = $this->entry($id, $name, $abbr, $rank + 1, $points, $played, $diff);
        }

        return ['name' => 'Campeonato Brasileiro', 'season' => ['displayName' => '2026'], 'children' => [['name' => '2026', 'standings' => ['entries' => $entries]]]];
    }

    private function entry(string $id, string $name, string $abbr, int $rank, int $points, int $played, int $diff = 0): array
    {
        $wins = intdiv($points, 3);

        return [
            'team' => ['id' => $id, 'displayName' => $name, 'abbreviation' => $abbr, 'logos' => [['href' => "https://a.espncdn.com/{$id}.png"]]],
            'stats' => [
                ['name' => 'rank', 'value' => $rank], ['name' => 'points', 'value' => $points], ['name' => 'gamesPlayed', 'value' => $played],
                ['name' => 'wins', 'value' => $wins], ['name' => 'ties', 'value' => $points - 3 * $wins], ['name' => 'losses', 'value' => 0],
                ['name' => 'pointsFor', 'value' => 20 + $diff], ['name' => 'pointsAgainst', 'value' => 20],
            ],
        ];
    }

    private function event(string $homeId, string $home, int $homeScore, string $awayId, string $away, int $awayScore, string $clock): array
    {
        $side = fn (string $where, string $id, string $abbr, int $score) => [
            'homeAway' => $where, 'score' => (string) $score, 'team' => ['id' => $id, 'displayName' => $abbr, 'abbreviation' => $abbr],
        ];

        return [
            'id' => "{$homeId}{$awayId}", 'date' => now()->toIso8601String(),
            'status' => ['type' => ['name' => 'STATUS_SECOND_HALF', 'state' => 'in'], 'displayClock' => $clock],
            'competitions' => [['competitors' => [$side('home', $homeId, $home, $homeScore), $side('away', $awayId, $away, $awayScore)]]],
        ];
    }
}
