<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Feeds\FeedException;
use App\Feeds\FeedManager;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TerraFeedTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://www.terra.com.br/esportes/futebol/brasileirao-serie-a/ao-vivo/alvorada-x-porto-sul/98260/';

    /** What the fake Terra page returns; tests change it between syncs. */
    private string $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();

        $this->page = $this->terraPage();
        Http::fake([
            'www.terra.com.br/*' => fn () => Http::response($this->page),
            'p1-cloud.trrsf.com/api/musa-api/matches-get*' => fn () => Http::response(['root' => ['result' => ['events' => [$this->apiMatch()]]]]),
            'p1-cloud.trrsf.com/api/musa-api/matches-wrap*' => fn () => Http::response(['root' => ['result' => ['previous' => [], 'next' => []]]]),
        ]);
    }

    public function test_terra_live_links_resolve_to_the_terra_reader(): void
    {
        $feeds = app(FeedManager::class);

        $reference = $feeds->resolve(self::URL.'?utm_source=x#narracao');
        $this->assertSame('terra', $reference->provider);
        $this->assertSame('terra-98260', $reference->externalId);
        $this->assertSame(self::URL, $reference->url);

        $this->expectException(FeedException::class);
        $this->expectExceptionMessage('no Terra (terra.com.br/esportes/.../ao-vivo/.../12345/)');
        $feeds->resolve('https://www.terra.com.br/esportes/futebol/noticia-qualquer.html');
    }

    public function test_a_terra_match_imports_with_lineups_stats_and_referee(): void
    {
        $game = $this->import();

        $this->assertSame('terra', $game->feed->provider);
        $this->assertSame('Alvorada FC', $game->homeTeam->name);
        $this->assertSame('POR', $game->awayTeam->short_name);
        $this->assertSame(GameStatus::SecondHalf, $game->status);
        $this->assertSame([1, 1], [$game->home_score, $game->away_score]);
        $this->assertSame([57, null], $game->currentMinute());
        $this->assertSame('2026-12-02 22:30:00', $game->kickoff_at->format('Y-m-d H:i:s'));
        $this->assertSame('Campeonato Brasileiro', $game->competition);
        $this->assertSame('Rodada 5', $game->round);
        $this->assertSame('Estádio Central', $game->venue);
        $this->assertSame('Ana Árbitra', $game->referee);

        $this->assertSame(11, $game->lineups()->where('team_id', $game->home_team_id)->where('is_starter', true)->count());
        $this->assertSame(1, $game->lineups()->where('team_id', $game->away_team_id)->where('is_starter', false)->count());
        $this->assertSame(12, $game->homeTeam->players()->count());

        $this->assertSame(['possession' => 58, 'shots' => 9, 'shots_on_target' => 4, 'corners' => 5, 'fouls' => 11, 'offsides' => 2], $game->stats['home']);
        $this->assertSame(42, $game->stats['away']['possession']);

        // The supplier id comes from the page's live ticker.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'matches-get') && $request['id'] === '5555');
    }

    public function test_terra_narration_becomes_typed_lances_at_the_right_minute(): void
    {
        $game = $this->import();
        $events = $game->events()->with(['player', 'relatedPlayer'])->get()->keyBy('external_id');

        $this->assertSame(8, $events->count());
        $this->assertTrue($events->every(fn ($e) => $e->source === 'terra'));

        $goal = $events['t200'];
        $this->assertSame(EventType::Goal, $goal->type);
        $this->assertSame([GameStatus::FirstHalf, 30, null], [$goal->period, $goal->minute, $goal->extra_minute]);
        $this->assertSame('Atacante Um', $goal->player->name);
        $this->assertSame('Gol do Alvorada! Atacante Um bate cruzado.', $goal->text);

        $penalty = $events['t450'];
        $this->assertSame(EventType::PenaltyGoal, $penalty->type);
        $this->assertSame([GameStatus::SecondHalf, 55], [$penalty->period, $penalty->minute]);
        $this->assertSame($game->away_team_id, $penalty->team_id);

        $yellow = $events['t300'];
        $this->assertSame(EventType::YellowCard, $yellow->type);
        $this->assertSame([45, 2], [$yellow->minute, $yellow->extra_minute]);
        $this->assertSame('Zagueiro Dois', $yellow->player->name);

        $this->assertSame(EventType::RedCard, $events['t420']->type);
        $this->assertSame('Volante Um', $events['t420']->player->name);
        $this->assertSame(50, $events['t420']->minute);

        $sub = $events['t400'];
        $this->assertSame(EventType::Substitution, $sub->type);
        $this->assertSame(48, $sub->minute);
        $this->assertSame(['Reserva Um', 'Atacante Dois'], [$sub->player->name, $sub->relatedPlayer->name]);

        $this->assertSame([EventType::Comment, GameStatus::Scheduled, 0], [$events['t100']->type, $events['t100']->period, $events['t100']->minute]);
        $this->assertSame([EventType::Comment, 1, 'Bola rolando!'], [$events['t150']->type, $events['t150']->minute, $events['t150']->text]);
        $this->assertSame(57, $events['t500']->minute);
    }

    public function test_a_resync_updates_without_duplicating(): void
    {
        $game = $this->import();
        $this->assertSame(8, $game->events()->count());

        // A new line arrives and the score changes on the page.
        $this->page = $this->terraPage(extraComment: true, homeGoals: 2);
        $this->post(route('admin.games.feed.sync', $game))->assertSessionHasNoErrors();

        $this->assertSame(9, $game->events()->count());
        $this->assertSame(1, $game->events()->where('external_id', 't200')->count());
        $this->assertDatabaseHas('game_events', ['game_id' => $game->id, 'external_id' => 't510', 'minute' => 59, 'text' => 'Escanteio para o Alvorada.']);
        $this->assertSame(2, $game->fresh()->home_score);
    }

    public function test_a_page_without_the_supplier_id_still_imports_the_narration(): void
    {
        $this->page = $this->terraPage(ticker: false);

        $game = $this->import();

        $this->assertSame('Alvorada', $game->homeTeam->name);
        $this->assertSame([1, 1], [$game->home_score, $game->away_score]);
        $this->assertSame(GameStatus::SecondHalf, $game->status);
        $this->assertSame('Estádio Central', $game->venue);
        $this->assertNull($game->referee);
        $this->assertSame(0, $game->stats['home']['shots']);
        $this->assertSame(0, $game->lineups()->count());

        $this->assertSame(8, $game->events()->count());
        $goal = $game->events()->where('type', EventType::Goal)->sole();
        $this->assertSame('Atacante Um', $goal->player->name);
        $this->assertSame($game->home_team_id, $goal->team_id);

        // Without squads a substitution can't be placed in a club, so the names stay in the text.
        $sub = $game->events()->where('type', EventType::Substitution)->sole();
        $this->assertSame('Substituição: entra Reserva Um, sai Atacante Dois.', $sub->text);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'matches-wrap') && $request['id'] === '101');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'matches-get'));
    }

    public function test_a_terra_page_that_is_not_a_match_gives_a_clear_error(): void
    {
        $this->page = '<html><body><article><h1>Notícia</h1><p>Texto qualquer.</p></article></body></html>';
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.import.store'), ['url' => self::URL])
            ->assertSessionHasErrors(['url' => 'Não encontrei os dados do jogo nessa página do Terra. Confira se é a página "ao vivo" da partida.']);

        $this->assertSame(0, Game::count());
    }

    private function import(): Game
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('admin.games.import.store'), ['url' => self::URL])->assertSessionHasNoErrors();

        return Game::query()->with(['feed', 'homeTeam', 'awayTeam'])->sole();
    }

    private function terraPage(bool $ticker = true, bool $extraComment = false, int $homeGoals = 1): string
    {
        $comment = fn (int $id, string $text) => "<div class=\"comment\" id=\"narration-{$id}\" data-id=\"{$id}\"><div class=\"comment-line\" itemprop=\"articleBody\">{$text}</div></div>";
        $card = fn (int $id, string $color, string $player, string $team, string $text) => "<div class=\"comment card-{$color}\" id=\"narration-{$id}\" data-id=\"{$id}\"><div class=\"comment-line\"><span class=\"card-{$color}__icon\"></span>"
            ."<div class=\"card-{$color}__player\">{$player}</div><div class=\"card-{$color}__team\">{$team}</div><div class=\"card-{$color}__text\">{$text}</div></div></div>";
        $goal = fn (int $id, string $player, string $team, string $text) => "<div class=\"comment goal-wrapper\" id=\"narration-{$id}\" data-id=\"{$id}\"><div class=\"comment-line\"><div class=\"goal\">"
            .'<div class="goal__title"><span class="icon icon-52 icon-solid icon-futbol-goal"></span> GOOOOOOOOL! </div>'
            ."<div class=\"goal__player\"><span class=\"goal__player__name\">{$player}</span><span class=\"goal__player__team\">{$team}</span></div><div class=\"goal__text\">{$text}</div></div></div></div>";
        $sub = fn (int $id, string $in, string $out) => "<div class=\"comment substitution\" id=\"narration-{$id}\" data-id=\"{$id}\"><div class=\"comment-line\"><div class=\"substitution__header\">SUBSTITUIÇÃO</div>"
            ."<div class=\"substitution__player-in\"><div class=\"substitution__player-in__info\"><span class=\"substitution__player-in__info__action\">ENTRA</span><span class=\"substitution__player-in__info__name\">{$in}</span></div></div>"
            ."<div class=\"substitution__player-out\"><div class=\"substitution__player-out__info\"><span class=\"substitution__player-out__info__action\">SAI</span><span class=\"substitution__player-out__info__name\">{$out}</span></div></div></div></div>";
        $item = fn (int $time, string ...$comments) => "<li class=\"time-{$time} live__content__narration__timeline-item\" data-time=\"{$time}\"><div class=\"live__content__narration__timeline-item__marker\">"
            ."<span class=\"time live__content__narration__timeline-item__marker-time\">{$time}'</span></div><div class=\"live__content__narration__timeline-item__content comments\">".implode('', $comments).'</div></li>';
        $phase = fn (string $id, int $gameTime, string ...$items) => "<div class=\"live__content__narration__expandable-card\" id=\"{$id}\" data-game-time-id=\"{$gameTime}\"><h3>Tempo</h3><ul>".implode('', $items).'</ul></div>';

        // Newest first, like the site.
        $narration = $phase('narration-2-half', 4,
            ...array_filter([
                $extraComment ? $item(14, $comment(510, 'Escanteio para o Alvorada.')) : null,
                $item(12, $comment(500, 'Pressão do Porto Sul.')),
                $item(10, $goal(450, 'Batedor Certo', 'Porto Sul', 'Gol de pênalti! Batedor Certo desloca o goleiro.')),
                $item(5, $card(420, 'red', 'Volante Um', 'Alvorada', 'Expulso por entrada violenta.')),
                $item(3, $sub(400, 'Reserva Um', 'Atacante Dois')),
            ]))
            .$phase('narration-1-half', 2,
                $item(47, $card(300, 'yellow', 'Zagueiro Dois', 'Porto Sul', 'Cartão amarelo para Zagueiro Dois.')),
                $item(30, $goal(200, 'Atacante Um', 'Alvorada', 'Gol do Alvorada! Atacante Um bate cruzado.')),
                $item(1, $comment(150, 'Bola rolando!')))
            .$phase('narration-pre-game', 1, $item(0, $comment(100, 'Times em campo.')));

        $feed = json_encode(['LIVE' => ['GROUPS' => ['GROUP' => [
            'destaque',
            ['CONTENT' => ['EVENT' => [['ID' => 11111, 'PROVIDER_EVENT_ID' => 1]]]],
            ['CONTENT' => ['EVENT' => [['ID' => 98260, 'PROVIDER_EVENT_ID' => 5555, 'GAME_INFO' => ['GAME_TIME' => ['ID' => 4]]]]]],
        ]]]]);

        $team = fn (string $side, string $id, string $name, int $goals) => "<div class=\"live__content__scoreboard__team live__content__scoreboard__team--{$side}\">"
            ."<img class=\"img-shield-{$side}\" src=\"//s1.trrsf.com/shields/{$id}.png\" alt=\"{$name}\"><span class=\"live__content__scoreboard__score__goals js-live-score-{$side}-goals\">{$goals}</span>"
            ."<div class=\"live__content__scoreboard__team__info\"><h4>{$name}</h4><div class=\"js-live-favorite-team\" data-musa-id=\"{$id}\"></div></div></div>";

        return '<!doctype html><html><head>'
            .($ticker ? "<script>window.feedLive = {$feed};</script>" : '')
            .'</head><body><div class="live__content__scoreboard"><h2 class="live__content__scoreboard__title">Campeonato Brasileiro</h2>'
            .'<span class="live__content__scoreboard__match-info__general-info">Estádio Central | 02/12/2026 19h30</span>'
            .$team('home', '101', 'Alvorada', $homeGoals).$team('away', '202', 'Porto Sul', 1)
            .'<span class="live__content__scoreboard__score__game-time js-match-timing">2º tempo</span></div>'
            .'<div class="live__content__narration">'.$narration.'</div></body></html>';
    }

    /** @return array<string, mixed> */
    private function apiMatch(): array
    {
        $squad = function (string $teamId, array $names) {
            $positions = ['Goleiro', 'Zagueiro', 'Zagueiro', 'Lateral', 'Lateral', 'Volante', 'Meia', 'Meia', 'Atacante', 'Atacante', 'Atacante'];
            $profiles = [];
            foreach ($positions as $i => $position) {
                $profiles[] = ['id' => $teamId.$i, 'name' => $names[$i] ?? "Jogador {$teamId}{$i}", 'number' => (string) ($i + 1), 'status' => 'F', 'name_position' => $position, 'show_order' => (string) ($i + 1)];
            }
            $profiles[] = ['id' => $teamId.'99', 'name' => $names['bench'], 'number' => '20', 'status' => 'R', 'name_position' => '', 'show_order' => ''];

            return ['id_team' => $teamId, 'name_team' => 'x', 'profiles' => $profiles];
        };
        $stats = fn (string $teamId, array $amounts) => ['id_team' => $teamId, 'athletes' => [['criterias' => array_map(
            fn ($id, $amount) => ['id' => (string) $id, 'label' => $id === 99 ? 'Impedimentos' : 'x', 'amount' => (string) $amount],
            array_keys($amounts), $amounts,
        )]]];

        return [
            'id' => '5555',
            'date' => '2026-12-02 19:30',
            'round' => '5',
            'championship' => ['name' => 'Campeonato Brasileiro'],
            'venue' => ['name' => 'Estádio Central', 'city' => 'Curitiba'],
            'officials' => [['name' => 'Bandeira Um', 'is_main' => 'N'], ['name' => 'Ana Árbitra', 'is_main' => 'Y']],
            'competitors' => [
                ['id_profile' => '101', 'name_competitor' => 'Alvorada FC', 'acronym' => 'ALV', 'home_team' => 'Y', 'url_picture' => 'http://s1.trrsf.com/musa/pro/alv.png'],
                ['id_profile' => '202', 'name_competitor' => 'Porto Sul', 'acronym' => 'POR', 'home_team' => 'N', 'url_picture' => 'http://s1.trrsf.com/musa/pro/por.png'],
            ],
            'squads' => [
                $squad('101', [5 => 'Volante Um', 8 => 'Atacante Um', 9 => 'Atacante Dois', 'bench' => 'Reserva Um']),
                $squad('202', [2 => 'Zagueiro Dois', 10 => 'Batedor Certo', 'bench' => 'Reserva Dois']),
            ],
            'statistics' => [
                $stats('101', [38 => 58, 40 => 9, 2 => 4, 6 => 5, 7 => 11, 99 => 2]),
                $stats('202', [38 => 42, 40 => 6, 2 => 1, 6 => 2, 7 => 14]),
            ],
        ];
    }
}
