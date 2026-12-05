<?php

namespace Tests\Feature;

use App\News\FootballNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    private bool $generalDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-05 12:00:00');

        config([
            'news.per_page' => 2,
            'news.feeds' => [
                ['name' => 'Jornal da Bola', 'url' => 'https://news.test/futebol.xml'],
                ['name' => 'Google Notícias', 'url' => 'https://news.test/google.xml'],
            ],
            'news.clubs' => [
                ['slug' => 'flamengo', 'name' => 'Flamengo', 'crest' => 'https://crest.test/fla.png', 'feed' => 'https://news.test/flamengo.xml', 'terms' => ['flamengo', 'mengao']],
                ['slug' => 'sao-paulo', 'name' => 'São Paulo', 'crest' => 'https://crest.test/spfc.png', 'feed' => 'https://news.test/sao-paulo.xml', 'terms' => ['sao paulo']],
                ['slug' => 'vitoria', 'name' => 'Vitória', 'crest' => 'https://crest.test/vit.png', 'feed' => 'https://news.test/vitoria.xml', 'terms' => ['vitoria-ba']],
            ],
        ]);

        Http::fake([
            'news.test/futebol.xml' => fn () => $this->generalDown ? Http::response('', 500) : Http::response($this->rss([
                ['Mengão vence e São Paulo empata na rodada', 'https://bola.test/1', '2026-12-05 11:00'],
                ['Seleção convocada para os amistosos', 'https://bola.test/2', '2026-12-05 10:00'],
                ['Vitória do Palmeiras no clássico', 'https://bola.test/3', '2026-12-05 09:00'],
                ['Notícia velha de futebol', 'https://bola.test/old', '2026-11-20 10:00'],
            ])),
            'news.test/google.xml' => Http::response($this->rss([
                ['Seleção convocada para os amistosos - Outro Jornal', 'https://outro.test/1', '2026-12-05 10:30', 'Outro Jornal'],
            ])),
            'news.test/flamengo.xml' => Http::response($this->rss([
                ['Técnico renova até 2028', 'https://bola.test/fla-1', '2026-12-05 08:00'],
            ])),
            'news.test/sao-paulo.xml' => Http::response('', 404),
            'news.test/vitoria.xml' => Http::response('not xml'),
        ]);
    }

    public function test_the_home_page_defers_the_latest_headlines(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->missing('news')
                ->loadDeferredProps('news', fn (Assert $reload) => $reload
                    ->has('news', 4)
                    ->where('news.0.title', 'Mengão vence e São Paulo empata na rodada')
                    ->where('news.0.clubs', ['flamengo', 'sao-paulo'])
                    ->where('news.0.image', 'https://bola.test/1.jpg')
                    // The same story from two feeds shows once.
                    ->where('news.1.title', 'Seleção convocada para os amistosos')
                    ->where('news.1.source', 'Jornal da Bola')
                    // "Vitória" names no club: the word has a second meaning.
                    ->where('news.2.clubs', [])
                    // A club's own feed files the headline under it.
                    ->where('news.3.clubs', ['flamengo'])
                )
            );
    }

    public function test_the_news_page_lists_clubs_and_pages_headlines(): void
    {
        $this->get('/noticias')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('News')
                ->where('club', null)
                ->has('clubs', 3)
                ->where('clubs.0', ['slug' => 'flamengo', 'name' => 'Flamengo', 'crest' => 'https://crest.test/fla.png'])
                ->has('news', 2)
                ->where('pagination.current', 1)
                ->where('pagination.last', 2)
                ->where('pagination.total', 4)
                ->where('pagination.prev', null)
                ->where('pagination.next', '/noticias?pagina=2')
            );

        $this->get('/noticias?pagina=2')
            ->assertInertia(fn (Assert $page) => $page
                ->has('news', 2)
                ->where('news.1.title', 'Técnico renova até 2028')
                ->where('pagination.prev', '/noticias?pagina=1')
                ->where('pagination.next', null)
            );

        // A page past the end shows the last one.
        $this->get('/noticias?pagina=99')
            ->assertInertia(fn (Assert $page) => $page->where('pagination.current', 2));
    }

    public function test_the_news_page_filters_by_club(): void
    {
        $this->get('/noticias?clube=flamengo')
            ->assertOk()
            ->assertSee('Notícias do Flamengo', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('club', 'flamengo')
                ->where('pagination.total', 2)
                ->where('news.0.title', 'Mengão vence e São Paulo empata na rodada')
                ->where('news.1.title', 'Técnico renova até 2028')
            );

        $this->get('/noticias?clube=sao-paulo')
            ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1));

        // An unknown club shows everything.
        $this->get('/noticias?clube=nao-existe')
            ->assertInertia(fn (Assert $page) => $page->where('club', null)->where('pagination.total', 4));
    }

    public function test_feeds_are_read_again_after_a_while_and_a_failing_feed_keeps_its_headlines(): void
    {
        $this->get('/noticias')->assertInertia(fn (Assert $page) => $page->where('pagination.total', 4));
        Http::assertSentCount(5);

        // Fresh: no new requests.
        $this->get('/noticias');
        Http::assertSentCount(5);

        $this->generalDown = true;
        $this->travel(11)->minutes();
        $this->get('/noticias');
        $this->assertSame(5 + 5, count(Http::recorded()));

        // The general feed failed: its headlines stay until they get old.
        $this->assertCount(4, Cache::get('news:football')['items']);

        $this->travel(7)->days();
        $this->get('/noticias');
        $this->assertSame([], Cache::get('news:football')['items']);
    }

    public function test_a_feed_with_a_timezone_has_its_dates_read_there_and_future_dates_are_not_trusted(): void
    {
        config(['news.clubs' => [], 'news.feeds' => [
            ['name' => 'ESPN', 'url' => 'https://news.test/espn.xml', 'timezone' => 'America/Sao_Paulo'],
            ['name' => 'Adiantado', 'url' => 'https://news.test/future.xml'],
        ]]);
        Http::fake([
            'news.test/espn.xml' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><item><title>Brasília como EST</title>'
                .'<link>https://espn.test/1</link><pubDate>Sat, 5 Dec 2026 08:30:00 EST</pubDate></item></channel></rss>'),
            'news.test/future.xml' => Http::response($this->rss([
                ['Relógio adiantado', 'https://futuro.test/1', '2026-12-05 12:05'],
                ['Data errada', 'https://futuro.test/2', '2026-12-05 18:00'],
            ])),
        ]);

        $this->assertSame(
            ['Relógio adiantado' => '2026-12-05T12:00:00+00:00', 'Brasília como EST' => '2026-12-05T11:30:00+00:00'],
            array_column(app(FootballNews::class)->items(), 'published_at', 'title'),
        );
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $items */
    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel><title>Feed</title>';
        foreach ($items as $item) {
            $xml .= '<item><title>'.htmlspecialchars($item[0]).'</title><link>'.$item[1].'</link>'
                .'<pubDate>'.date(DATE_RSS, (int) strtotime($item[2].' UTC')).'</pubDate>'
                .(isset($item[3]) ? '<source url="https://x.test">'.$item[3].'</source>' : '<media:content url="'.$item[1].'.jpg" medium="image"/>')
                .'</item>';
        }

        return $xml.'</channel></rss>';
    }
}
