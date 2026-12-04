<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Support\MatchMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ShareMetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function game(array $attributes = [], ?callable $state = null): Game
    {
        $factory = Game::factory()
            ->for(Team::factory()->state(['name' => 'Juventude', 'short_name' => 'JUV']), 'homeTeam')
            ->for(Team::factory()->state(['name' => 'Caxias', 'short_name' => 'CAX']), 'awayTeam');

        if ($state) {
            $factory = $state($factory);
        }

        return $factory->create([
            'competition' => 'Copa Serra Gaúcha',
            'round' => 'Rodada 3',
            'venue' => 'Estádio Alfredo Jaconi',
            ...$attributes,
        ]);
    }

    public function test_a_scheduled_match_page_describes_kickoff_for_link_previews(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');
        $game = $this->game(['kickoff_at' => Carbon::parse('2026-12-05 22:00:00', 'UTC')]);

        $response = $this->get($game->publicUrl())->assertOk();

        $response->assertSee('<meta property="og:title" content="Juventude x Caxias">', false)
            ->assertSee('<link rel="canonical" href="'.$game->publicUrl().'">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('Copa Serra Gaúcha, Rodada 3. Sábado, 05/12 às 19h (Brasília) no Estádio Alfredo Jaconi.')
            ->assertSee('<title>Juventude x Caxias - '.config('app.name').'</title>', false)
            ->assertSee('"@type":"SportsEvent"', false)
            ->assertSee('"startDate":"2026-12-05T19:00:00-03:00"', false)
            ->assertDontSee('<meta name="robots" content="noindex">', false);

        if (extension_loaded('gd')) {
            $response->assertSee(route('games.image', $game).'?v=', false);
        } else {
            $response->assertSee(url('og-image.png'), false);
        }
    }

    public function test_a_live_match_shows_the_score_and_scorers(): void
    {
        $game = $this->game(state: fn ($f) => $f->live());
        $scorer = Player::factory()->for($game->homeTeam)->create(['name' => 'Ana Souza']);
        $game->events()->create([
            'type' => EventType::Goal,
            'team_id' => $game->home_team_id,
            'player_id' => $scorer->id,
            'period' => GameStatus::FirstHalf,
            'minute' => 12,
        ]);
        $game->update(['home_score' => 1]);

        $this->get($game->publicUrl())
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Ao vivo: Juventude 1 x 0 Caxias">', false)
            ->assertSee('Placar ao vivo pela Copa Serra Gaúcha, Rodada 3')
            ->assertSee("Gols de Juventude: Souza 12'.")
            ->assertSee('Acompanhe a narração lance a lance');
    }

    public function test_a_goal_logged_after_the_final_whistle_is_listed_last(): void
    {
        $game = $this->game(['home_score' => 2], fn ($f) => $f->finished());
        $goal = ['type' => EventType::Goal, 'team_id' => $game->home_team_id];
        $game->events()->create([...$goal, 'period' => GameStatus::SecondHalf, 'minute' => 60]);
        // Logged without a minute once the match was over: stamped 90', period "finished".
        $game->events()->create([...$goal, 'period' => GameStatus::Finished, 'minute' => 90]);

        $this->get($game->publicUrl())->assertSee("Gols de Juventude: Gol 60', Gol 90'.");
    }

    public function test_a_finished_match_shows_the_result(): void
    {
        $game = $this->game(['home_score' => 3, 'away_score' => 1], fn ($f) => $f->finished());

        $this->get($game->publicUrl())
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Fim de jogo: Juventude 3 x 1 Caxias">', false)
            ->assertSee('Fim de jogo pela Copa Serra Gaúcha, Rodada 3 no Estádio Alfredo Jaconi.')
            ->assertSee('Veja a narração completa');
    }

    public function test_hidden_stats_are_not_promised_in_the_description(): void
    {
        $game = $this->game(['show_stats' => false]);

        $description = MatchMeta::forGame($game)['description'];

        $this->assertStringEndsWith('lance a lance, escalações.', $description);
        $this->assertStringNotContainsString('estatísticas', $description);
    }

    public function test_the_home_page_has_share_tags_and_counts_live_matches(): void
    {
        $this->game(state: fn ($f) => $f->live());

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<meta property="og:image" content="'.url('og-image.png').'">', false)
            ->assertSee('Um jogo ao vivo agora.')
            ->assertSee('<title>Jogos - '.config('app.name').'</title>', false)
            ->assertDontSee('<meta name="robots" content="noindex">', false);
    }

    public function test_private_pages_ask_search_engines_not_to_index_them(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('og:title', false);
    }

    public function test_the_share_image_is_a_1200_by_630_png(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not installed.');
        }

        $game = $this->game(['home_score' => 2], fn ($f) => $f->live());

        $response = $this->get(route('games.image', $game))->assertOk();

        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('max-age=60', $response->headers->get('Cache-Control'));
        [$width, $height] = getimagesizefromstring($response->getContent());
        $this->assertSame([1200, 630], [$width, $height]);
    }

    public function test_the_image_url_changes_after_a_goal(): void
    {
        $game = $this->game(state: fn ($f) => $f->live());
        $before = MatchMeta::imageVersion($game);

        $game->update(['home_score' => 1]);

        $this->assertNotSame($before, MatchMeta::imageVersion($game->fresh()));
    }

    public function test_links_use_the_public_https_address_behind_a_trusted_proxy(): void
    {
        $game = $this->game();
        $path = $game->publicUrl(absolute: false);
        $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'placar.example', 'X-Forwarded-Port' => '443'];

        $this->withHeaders($headers)->get($path)
            ->assertOk()
            ->assertDontSee('https://placar.example', false);

        config(['trustedproxy.proxies' => '*']);

        $this->withHeaders($headers)->get($path)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://placar.example'.$path.'">', false)
            ->assertSee('<meta property="og:url" content="https://placar.example'.$path.'">', false);
    }

    public function test_match_pages_have_a_readable_address_and_old_links_still_work(): void
    {
        $game = Game::factory()
            ->for(Team::factory()->state(['name' => 'Grêmio']), 'homeTeam')
            ->for(Team::factory()->state(['name' => 'São Paulo']), 'awayTeam')
            ->create(['competition' => 'Campeonato Brasileiro']);
        $url = url("/{$game->id}/gremio-x-sao-paulo-campeonato-brasileiro");

        $this->assertSame($url, $game->publicUrl());
        $this->get($url)->assertOk();

        // Missing, wrong or outdated slug, and the old /jogos/ID address, all move to the one address.
        $this->get("/{$game->id}")->assertMovedPermanently()->assertRedirect($url);
        $this->get("/{$game->id}/flamengo-x-vasco")->assertMovedPermanently()->assertRedirect($url);
        $this->get("/jogos/{$game->id}")->assertMovedPermanently()->assertRedirect($url);
        $this->get("/{$game->id}/x?utm_source=whatsapp")->assertRedirect("{$url}?utm_source=whatsapp");

        $game->homeTeam->update(['name' => 'Grêmio FBPA']);
        $this->get($url)->assertRedirect(url("/{$game->id}/gremio-fbpa-x-sao-paulo-campeonato-brasileiro"));

        $this->get('/999999/qualquer-coisa')->assertNotFound();
        $this->get(route('home'))->assertOk();
    }
}
