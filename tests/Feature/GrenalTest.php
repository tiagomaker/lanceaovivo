<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Grenal\GrenalMedia;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GrenalTest extends TestCase
{
    use RefreshDatabase;

    private bool $newsDown = false;

    private bool $allDown = false;

    private ?string $youtubeBody = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-03 10:00:00');

        config([
            'grenal.news' => [
                ['name' => 'Jornal Azul', 'url' => 'https://news.test/gremio.xml', 'club' => 'gremio'],
                ['name' => 'Google Notícias', 'url' => 'https://news.test/google.xml', 'club' => 'both'],
            ],
            'grenal.youtube' => [['name' => 'Canal Tricolor', 'id' => 'UCabc123', 'club' => 'gremio']],
            'grenal.radios' => [['name' => 'Rádio Teste', 'frequency' => '100,1 FM', 'url' => 'https://radio.test/ao-vivo']],
            'grenal.programs' => [
                ['name' => 'Resenha da Tarde', 'channel' => 'Rádio Teste', 'kind' => 'radio', 'region' => 'RS', 'start' => '13:00', 'end' => '14:30', 'url' => null, 'days' => [1, 2, 3, 4, 5]],
                ['name' => 'Bola da Manhã', 'channel' => 'TV Teste', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '07:30', 'end' => '08:30', 'url' => null, 'days' => [4]],
                ['name' => 'Só no domingo', 'channel' => 'TV Teste', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '11:00', 'end' => null, 'url' => null, 'days' => [7]],
                ['name' => 'Especial de ontem', 'channel' => 'TV Teste', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '20:00', 'end' => null, 'url' => null, 'days' => [3], 'date' => '2026-12-02'],
            ],
        ]);

        Http::fake(fn () => $this->allDown ? Http::response('', 500) : null);
        Http::fake([
            'site.web.api.espn.com/apis/v2/sports/soccer/bra.1/standings*' => Http::response($this->standings()),
            'site.web.api.espn.com/*' => Http::response(['events' => []]),
            'news.test/gremio.xml' => fn () => $this->newsDown ? Http::response('', 500) : Http::response($this->rss([
                ['Grêmio comemora a permanência na Série A', 'https://azul.test/1', '2026-12-03 08:00'],
                ['Treino na véspera das férias', 'https://azul.test/2', '2026-12-02 20:00'],
                ['Notícia velha do Grêmio', 'https://azul.test/old', '2026-11-20 10:00'],
            ])),
            'news.test/google.xml' => fn () => Http::response($this->rss([
                ['Inter é rebaixado após derrota para o Cruzeiro - Jornal Vermelho', 'https://verm.test/1', '2026-12-03 01:00', 'Jornal Vermelho'],
                ['Grenal de 2027 só na Copa? - Jornal Neutro', 'https://neutro.test/1', '2026-12-03 09:00', 'Jornal Neutro'],
            ])),
            'www.youtube.com/feeds/videos.xml*' => fn () => Http::response($this->youtubeBody ?? $this->youtube()),
        ]);
    }

    private function club(string $name): Team
    {
        return Team::factory()->create(['name' => $name]);
    }

    public function test_the_page_tells_the_round_of_both_clubs_from_the_site_and_espn(): void
    {
        $gremio = $this->club('Grêmio');
        $inter = $this->club('Internacional');
        $scorer = Player::factory()->create(['team_id' => $gremio->id, 'name' => 'Artilheiro Azul']);

        $win = Game::factory()->create([
            'home_team_id' => $gremio->id, 'away_team_id' => $this->club('Mirassol')->id,
            'kickoff_at' => '2026-12-03 00:30:00', 'status' => GameStatus::Finished, 'home_score' => 1, 'away_score' => 0,
        ]);
        $win->events()->create(['type' => EventType::Goal, 'team_id' => $gremio->id, 'player_id' => $scorer->id, 'minute' => 67, 'period' => GameStatus::SecondHalf]);

        Game::factory()->create([
            'home_team_id' => $this->club('Cruzeiro')->id, 'away_team_id' => $inter->id,
            'kickoff_at' => '2026-12-03 00:30:00', 'status' => GameStatus::Finished, 'home_score' => 3, 'away_score' => 2,
        ]);
        // An older Grenal doesn't count as the last match.
        Game::factory()->create(['home_team_id' => $inter->id, 'away_team_id' => $gremio->id, 'kickoff_at' => '2026-10-01 20:00:00', 'status' => GameStatus::Finished]);

        $this->get('/grenal')
            ->assertOk()
            ->assertSee('o Grêmio fica na Série A, o Inter cai para a B', false)
            ->assertSee('og-grenal.png', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Grenal')
                ->where('matches.gremio.id', $win->id)
                ->where('matches.gremio.club_side', 'home')
                ->where('matches.gremio.goals.0.player', 'Artilheiro Azul')
                ->where('matches.gremio.goals.0.side', 'home')
                ->where('matches.inter.away_team.name', 'Internacional')
                ->where('matches.inter.club_side', 'away')
                ->where('table.rows.0.rank', 13)
                ->where('table.rows.3.name', 'Grêmio')
                ->where('table.rows.3.club', 'gremio')
                ->where('table.rows.5.club', 'inter')
                ->has('table.rows', 8)
                ->where('radios.0.name', 'Rádio Teste'));
    }

    public function test_todays_schedule_lists_only_todays_shows_in_order(): void
    {
        // 2026-12-03 is a Thursday.
        $this->get('/grenal')->assertInertia(fn (Assert $page) => $page
            ->where('today', '2026-12-03')
            ->has('programs', 2)
            ->where('programs.0.name', 'Bola da Manhã')
            ->where('programs.1.name', 'Resenha da Tarde')
            ->missing('programs.0.days'));
    }

    public function test_news_and_videos_come_from_the_feeds_newest_first_and_tagged_by_club(): void
    {
        $this->get('/grenal')->assertInertia(fn (Assert $page) => $page
            ->has('media.news', 4)
            ->where('media.news.0.title', 'Grenal de 2027 só na Copa?')
            ->where('media.news.0.source', 'Jornal Neutro')
            ->where('media.news.0.club', 'both')
            ->where('media.news.1.title', 'Grêmio comemora a permanência na Série A')
            ->where('media.news.1.club', 'gremio')
            ->where('media.news.1.image', 'https://azul.test/1.jpg')
            ->where('media.news.2.club', 'inter')
            // A headline that names no club takes its feed's club.
            ->where('media.news.3.title', 'Treino na véspera das férias')
            ->where('media.news.3.club', 'gremio')
            ->has('media.videos', 1)
            ->where('media.videos.0.id', 'vid_Azul-01')
            ->where('media.videos.0.channel', 'Canal Tricolor'));
    }

    public function test_one_busy_channel_does_not_fill_the_video_list(): void
    {
        config(['grenal.videos_per_channel' => 1]);
        $this->youtubeBody = str_replace(
            '<published>2026-11-01T02:00:00+00:00</published>', '<published>2026-12-03T05:00:00+00:00</published>', $this->youtube(),
        );

        $this->get('/grenal')->assertInertia(fn (Assert $page) => $page
            ->has('media.videos', 1)
            ->where('media.videos.0.id', 'vid_Old-001'));
    }

    public function test_the_feeds_are_read_again_after_a_while_keeping_what_a_broken_source_had(): void
    {
        $this->get('/grenal')->assertOk();
        Http::assertSentCount(5);

        // Fresh: nobody fetches anything.
        $this->get('/grenal')->assertOk();
        Http::assertSentCount(5);

        // Stale: the page is served from the cache and refreshed afterwards.
        $this->travel(11)->minutes();
        $this->newsDown = true;
        $this->get('/grenal')->assertOk();
        $this->assertGreaterThan(5, count(Http::recorded()));

        $media = Cache::get('grenal:media');
        $this->assertSame(now()->toIso8601String(), $media['updated_at']);
        $this->assertContains('https://verm.test/1', array_column($media['news'], 'url'));
    }

    public function test_every_source_down_on_the_first_visit_still_shows_the_page(): void
    {
        $this->allDown = true;

        $this->get('/grenal')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('media.news', [])
            ->where('media.videos', [])
            ->where('table', null)
            ->where('matches.gremio', null));

        $this->assertNotNull(app(GrenalMedia::class)->get());
    }

    /** @param  array<int, array{0: string, 1: string, 2: string, 3?: string}>  $items */
    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel><title>Feed</title>';
        foreach ($items as $item) {
            $xml .= '<item><title>'.htmlspecialchars($item[0]).'</title><link>'.$item[1].'</link>'
                .'<pubDate>'.date(DATE_RSS, strtotime($item[2].' UTC')).'</pubDate>'
                .(isset($item[3]) ? '<source url="https://x.test">'.$item[3].'</source>' : '<media:content url="'.$item[1].'.jpg" medium="image"/>')
                .'</item>';
        }

        return $xml.'</channel></rss>';
    }

    private function youtube(): string
    {
        return '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/">'
            .'<entry><yt:videoId>vid_Azul-01</yt:videoId><title>Grêmio fica! Os bastidores da vitória</title><published>2026-12-03T02:00:00+00:00</published></entry>'
            .'<entry><yt:videoId>vid_Old-001</yt:videoId><title>Vídeo antigo</title><published>2026-11-01T02:00:00+00:00</published></entry>'
            .'</feed>';
    }

    private function standings(): array
    {
        $teams = ['Flamengo', 'Palmeiras', 'Cruzeiro', 'Fluminense', 'Bahia', 'Athletico Paranaense', 'Santos', 'Red Bull Bragantino', 'Vasco da Gama', 'Atlético-MG',
            'São Paulo', 'Corinthians', 'Coritiba', 'Vitória', 'Mirassol', 'Grêmio', 'Botafogo', 'Internacional', 'Remo', 'Chapecoense'];
        $points = [82, 75, 72, 63, 60, 58, 56, 53, 53, 52, 49, 47, 47, 44, 44, 44, 43, 41, 32, 25];

        $entries = [];
        foreach ($teams as $i => $name) {
            $entries[] = [
                'team' => ['id' => (string) ($i + 1), 'displayName' => $name, 'abbreviation' => mb_strtoupper(mb_substr($name, 0, 3))],
                'note' => $i >= 16 ? ['description' => 'Relegation', 'color' => '#ff0000'] : null,
                'stats' => [
                    ['name' => 'rank', 'value' => $i + 1], ['name' => 'points', 'value' => $points[$i]], ['name' => 'gamesPlayed', 'value' => 38],
                    ['name' => 'wins', 'value' => 10], ['name' => 'ties', 'value' => 0], ['name' => 'losses', 'value' => 0],
                    ['name' => 'pointsFor', 'value' => 40], ['name' => 'pointsAgainst', 'value' => 45],
                ],
            ];
        }

        return ['name' => 'Campeonato Brasileiro', 'season' => ['displayName' => '2026'], 'children' => [['name' => '2026', 'standings' => ['entries' => $entries]]]];
    }
}
