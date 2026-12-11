<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Feeds\CrestDownloader;
use App\Feeds\Data\MatchSnapshot;
use App\Feeds\Data\TeamData;
use App\Feeds\FeedQueue;
use App\Feeds\FeedSynchronizer;
use App\Jobs\SendGoalNotification;
use App\Models\Game;
use App\Models\GameFeed;
use App\Models\PushSubscription;
use App\Models\Team;
use App\Models\User;
use App\Support\LineupBuilder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GameFeedTest extends TestCase
{
    use RefreshDatabase;

    /** What the fake ESPN summary currently returns; tests change it between syncs. */
    private array $summary;

    private int $summaryStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();

        $this->summary = $this->espnSummary();
        Http::fake([
            'site.web.api.espn.com/*/scoreboard*' => fn () => Http::response($this->espnScoreboard()),
            'site.web.api.espn.com/*/teams/*/roster*' => fn () => Http::response(['athletes' => []]),
            'site.web.api.espn.com/*/summary*' => fn () => Http::response($this->summary, $this->summaryStatus),
        ]);
    }

    public function test_the_import_screen_lists_the_days_matches(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.games.import', ['league' => 'bra.1', 'date' => '2026-12-02']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/games/Import')
                ->where('league', 'bra.1')
                ->where('date', '2026-12-02')
                ->has('matches', 1)
                ->where('matches.0.external_id', '9001')
                ->where('matches.0.home.name', 'Alvorada FC')
                ->where('matches.0.game_id', null)
                ->where('error', null));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'bra.1/scoreboard')
            && $request['dates'] === '20261202' && $request['lang'] === 'pt');
    }

    public function test_importing_a_match_creates_the_game_and_fills_it_in(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1'])
            ->assertSessionHasNoErrors();

        $game = Game::query()->with('homeTeam', 'awayTeam', 'feed')->sole();

        $this->assertSame('Alvorada FC', $game->homeTeam->name);
        $this->assertSame('ALV', $game->homeTeam->short_name);
        $this->assertSame('#0a7a3d', $game->homeTeam->primary_color);
        $this->assertSame('espn:100', $game->homeTeam->external_id);
        $this->assertSame('Campeonato Brasileiro', $game->competition);
        $this->assertSame('Estádio Central', $game->venue);
        $this->assertSame('Ana Árbitra', $game->referee);

        $this->assertSame(GameStatus::SecondHalf, $game->status);
        $this->assertSame([1, 0], [$game->home_score, $game->away_score]);
        $this->assertSame(55, $game->stats['home']['possession']);
        $this->assertSame(45, $game->stats['away']['possession']);
        $this->assertSame(9, $game->stats['home']['shots']);

        // The clock follows the second-half kickoff the source reported.
        $this->assertSame([61, null], $game->currentMinute());

        $this->assertSame(11, $game->lineups()->where('team_id', $game->home_team_id)->where('is_starter', true)->count());
        $this->assertSame(13, $game->homeTeam->players()->count());

        $goal = $game->events()->where('type', EventType::Goal)->sole();
        $this->assertSame('espn', $goal->source);
        $this->assertSame(23, $goal->minute);
        $this->assertSame('Atacante Um', $goal->player->name);
        $this->assertSame('Meia Um', $goal->relatedPlayer->name);

        // Narration lines come in too, but not the one that repeats the goal.
        $comments = $game->events()->whereIn('type', [EventType::Comment, EventType::Chance])->pluck('text');
        $this->assertContains('Chute de fora da área.', $comments);
        $this->assertNotContains('Gol repetido na narração.', $comments);

        $this->assertTrue($game->feed->enabled);
        $this->assertNotNull($game->feed->last_synced_at);
        $this->assertNull($game->feed->last_error);
    }

    public function test_an_intercontinental_cup_match_keeps_the_cups_name_in_portuguese(): void
    {
        $this->actingAs(User::factory()->create());
        $this->summary['header']['league'] = ['slug' => 'fifa.intercontinental_cup', 'name' => 'FIFA Intercontinental Cup'];

        $this->post(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'fifa.intercontinental_cup'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Copa Intercontinental', Game::query()->sole()->competition);
    }

    public function test_the_search_list_imports_in_place_and_several_at_once(): void
    {
        $this->actingAs(User::factory()->create());

        // The list sends plain JSON requests and stays on the page.
        $first = $this->postJson(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1'])
            ->assertOk()
            ->assertJsonPath('created', true)
            ->assertJsonPath('toast.type', 'success');
        $game = Game::query()->sole();
        $this->assertSame($game->id, $first->json('game_id'));

        $this->postJson(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1'])
            ->assertOk()
            ->assertJsonPath('game_id', $game->id)
            ->assertJsonPath('created', false);

        $this->postJson(route('admin.games.import.store'), ['league' => 'bra.1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('external_id');

        // The search page then shows it as imported.
        $this->get(route('admin.games.import', ['league' => 'bra.1', 'date' => '2026-12-02']))
            ->assertInertia(fn (Assert $page) => $page->where('matches.0.game_id', $game->id));
    }

    public function test_syncing_again_changes_nothing_and_importing_twice_reuses_the_game(): void
    {
        $game = $this->import();
        $before = $game->events()->count();

        $this->artisan('feeds:sync', ['--game' => $game->id])->assertSuccessful();
        $this->assertSame($before, $game->events()->count());

        $this->actingAs(User::factory()->create())
            ->post(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1'])
            ->assertRedirect(route('admin.games.live', $game));

        $this->assertSame(1, Game::count());
        $this->assertSame(2, Team::count());
    }

    public function test_a_lineup_that_cannot_be_saved_never_stops_the_score_and_lances(): void
    {
        $game = $this->import();
        $game->events()->delete();
        $game->feed->forceFill(['lineup_hash' => null, 'dismissed' => []])->save();

        // Any failure while writing the lineup (here, the database refusing it).
        DB::statement("create trigger refuse_lineups before insert on game_lineups begin select raise(abort, 'refused'); end");
        Exceptions::fake();

        $this->artisan('feeds:sync', ['--game' => $game->id])->assertSuccessful();

        Exceptions::assertReported(fn (QueryException $e) => str_contains($e->getMessage(), 'refused'));

        $feed = $game->feed->fresh();
        $this->assertNull($feed->last_error);
        $this->assertSame(0, $feed->failures);
        $this->assertGreaterThan(0, $game->events()->count());
    }

    public function test_each_player_is_saved_once_even_when_listed_twice(): void
    {
        $game = $this->import();
        $players = $game->homeTeam->players()->orderBy('id')->pluck('id')->all();
        $starters = array_slice($players, 0, 11);

        LineupBuilder::save($game, $game->home_team_id, [...$starters, $starters[0]], [$players[11], $players[11], $starters[1]]);

        $this->assertSame(11, $game->lineups()->where('team_id', $game->home_team_id)->where('is_starter', true)->count());
        $this->assertSame([$players[11]], $game->lineups()->where('team_id', $game->home_team_id)->where('is_starter', false)->pluck('player_id')->all());
    }

    public function test_due_matches_are_updated_one_at_a_time_by_the_queue(): void
    {
        $game = $this->import();
        $game->feed->forceFill(['next_sync_at' => now()->subMinute(), 'last_synced_at' => null])->save();

        // Another worker has the queue: this one leaves it alone.
        $lock = Cache::lock('feeds:queue', 60);
        $lock->get();
        $this->assertNull(app(FeedQueue::class)->work(4, 20));
        $lock->release();

        $this->assertSame(1, app(FeedQueue::class)->work(4, 20));
        $this->assertNotNull($game->feed->fresh()->last_synced_at);
        $this->assertTrue($game->feed->fresh()->next_sync_at->isFuture());

        // Nothing due any more.
        $this->assertSame(0, app(FeedQueue::class)->work(4, 20));
    }

    public function test_the_same_match_is_never_updated_twice_at_once(): void
    {
        $game = $this->import();
        $lock = Cache::lock("feeds:sync:{$game->feed->id}", 60);
        $lock->get();

        $this->artisan('feeds:sync', ['--game' => $game->id])
            ->expectsOutputToContain('já está sendo atualizada')
            ->assertSuccessful();
        $this->assertSame(0, $game->feed->fresh()->failures);

        $lock->release();
    }

    public function test_the_sites_traffic_gives_the_queue_a_turn_when_cron_is_slow(): void
    {
        $game = $this->import();
        auth()->logout();
        $game->feed->forceFill(['next_sync_at' => now()->subMinute(), 'last_synced_at' => null])->save();
        config(['lanceaovivo.background_work.enabled' => true]);

        $this->get(route('home'))->assertOk();

        $this->assertNotNull($game->feed->fresh()->last_synced_at);
    }

    public function test_the_narrator_keeps_their_own_lances_edits_and_deletions(): void
    {
        $game = $this->import();
        $this->actingAs(User::factory()->create());

        // A lance of their own, typed alongside the feed.
        $this->post(route('admin.games.events.store', $game), ['type' => 'comment', 'text' => 'Que clima no estádio!'])
            ->assertSessionHasNoErrors();

        $card = $game->events()->where('type', EventType::YellowCard)->sole();
        $this->put(route('admin.games.events.update', [$game, $card]), [
            'type' => 'yellow_card', 'team_id' => $card->team_id, 'text' => 'Amarelo merecido.',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($card->fresh()->locked);

        $chance = $game->events()->where('type', EventType::Chance)->first();
        $this->delete(route('admin.games.events.destroy', [$game, $chance]))->assertSessionHasNoErrors();

        $this->summary['keyEvents'][4]['text'] = 'Texto novo da fonte.';
        app(FeedSynchronizer::class)->sync($game->feed->fresh());

        $this->assertSame('Amarelo merecido.', $card->fresh()->text);
        $this->assertDatabaseHas('game_events', ['game_id' => $game->id, 'text' => 'Que clima no estádio!', 'source' => null]);
        $this->assertDatabaseMissing('game_events', ['game_id' => $game->id, 'external_id' => $chance->external_id]);
        $this->assertContains($chance->external_id, $game->feed->fresh()->dismissed);
    }

    public function test_a_goal_ruled_out_at_the_source_leaves_the_match(): void
    {
        $game = $this->import();
        $this->assertSame(1, $game->fresh()->home_score);

        // VAR: the goal disappears from the key events and the score goes back to 0-0.
        array_splice($this->summary['keyEvents'], 3, 1);
        $this->summary['header']['competitions'][0]['competitors'][0]['score'] = '0';

        app(FeedSynchronizer::class)->sync($game->feed->fresh());

        $game->refresh();
        $this->assertSame(0, $game->home_score);
        $this->assertFalse($game->events()->where('type', EventType::Goal)->exists());
    }

    public function test_imported_teams_keep_a_copy_of_the_source_crest_for_link_previews(): void
    {
        Storage::fake('public');
        $logo = 'https://a.espncdn.com/i/teamlogos/soccer/500/100.png';
        $this->summary['header']['competitions'][0]['competitors'][0]['team']['logos'] = [['href' => $logo]];
        $this->summary['header']['competitions'][0]['competitors'][1]['team']['logos'] = [['href' => 'https://a.espncdn.com/i/teamlogos/soccer/500/200.png']];
        Http::fake([
            'a.espncdn.com/*/100.png' => Http::response($this->png(), 200, ['Content-Type' => 'image/png']),
            'a.espncdn.com/*/200.png' => Http::response('<html>not an image</html>', 200),
        ]);

        $game = $this->import();
        $home = $game->homeTeam->fresh();
        $away = $game->awayTeam->fresh();

        $this->assertNotNull($home->crest_path);
        $this->assertNull($home->crest_link);
        Storage::disk('public')->assertExists($home->crest_path);
        $this->assertStringEndsWith('.png', $home->crest_path);
        // Not an image: the team keeps the link and the drawn crest in previews.
        $this->assertNull($away->crest_path);
        $this->assertSame('https://a.espncdn.com/i/teamlogos/soccer/500/200.png', $away->crest_link);

        $this->get(route('games.image', $game))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_crests_are_only_fetched_from_the_sources_and_never_replace_the_narrators_choice(): void
    {
        Storage::fake('public');
        Http::fake(['a.espncdn.com/*' => Http::response($this->png(), 200)]);

        $this->assertFalse(CrestDownloader::allowed('https://example.test/crest.png'));
        $this->assertFalse(CrestDownloader::allowed('http://a.espncdn.com/x.png'));
        $this->assertFalse(CrestDownloader::allowed('https://espncdn.com.evil.test/x.png'));
        $this->assertTrue(CrestDownloader::allowed('https://s.sde.globo.com/media/x.png'));

        $uploaded = Team::factory()->create(['external_id' => '1', 'crest_path' => 'crests/mine.png']);
        $elsewhere = Team::factory()->create(['external_id' => '2', 'crest_link' => 'https://example.test/crest.png']);
        $imported = Team::factory()->create(['external_id' => '3', 'crest_link' => 'https://a.espncdn.com/i/teamlogos/soccer/500/3.png']);
        $narrators = Team::factory()->create(['crest_link' => 'https://a.espncdn.com/i/teamlogos/soccer/500/4.png']);

        $this->artisan('feeds:crests')->expectsOutputToContain('1 de 2 escudos salvos')->assertSuccessful();

        $this->assertSame('crests/mine.png', $uploaded->fresh()->crest_path);
        $this->assertNull($elsewhere->fresh()->crest_path);
        $this->assertNotNull($imported->fresh()->crest_path);
        $this->assertNull($narrators->fresh()->crest_path, 'teams the narrator created are left alone');
        Http::assertSentCount(1);
    }

    public function test_a_goal_arriving_from_the_source_alerts_followers_but_old_goals_do_not(): void
    {
        Queue::fake();
        config(['push.public_key' => 'BPublicKey', 'push.private_key' => 'private']);
        $game = $this->import();
        $oldGoal = $game->events()->where('type', EventType::Goal)->sole();

        $this->summary['keyEvents'][] = ['id' => 'g2', 'type' => ['type' => 'goal'], 'period' => ['number' => 2], 'clock' => ['displayValue' => "60'"],
            'team' => ['id' => '200'], 'text' => 'Gol do Porto Sul!', 'participants' => [['athlete' => ['id' => '22', 'displayName' => 'Zagueiro Um']]]];
        $this->summary['header']['competitions'][0]['competitors'][1]['score'] = '1';
        app(FeedSynchronizer::class)->sync($game->feed->fresh());

        $newGoal = $game->events()->where('external_id', 'kg2')->sole();
        Queue::assertPushed(SendGoalNotification::class, fn (SendGoalNotification $job) => $job->eventId === $newGoal->id);

        // The 23rd-minute goal that came with the import is old news: the job drops it before sending anything.
        $game->pushSubscriptions()->create([
            'endpoint_hash' => PushSubscription::hashEndpoint('https://push.example.test/1'),
            'endpoint' => 'https://push.example.test/1', 'public_key' => 'k', 'auth_token' => 'a',
        ]);
        (new SendGoalNotification($oldGoal->id))->handle();
        $this->assertSame(1, PushSubscription::query()->count());
    }

    public function test_options_choose_what_the_feed_may_touch(): void
    {
        $game = $this->import();
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.games.feed.update', $game), [
            'options' => ['narration' => false, 'stats' => false],
            'interval_seconds' => 120,
        ])->assertSessionHasNoErrors();

        $feed = $game->feed->fresh();
        $this->assertFalse($feed->wants('narration'));
        $this->assertTrue($feed->wants('events'));
        $this->assertSame(120, $feed->interval_seconds);

        $this->summary['commentary'][] = [
            'sequence' => 9, 'time' => ['displayValue' => "62'"], 'text' => 'Linha que não deve entrar.',
        ];
        $this->summary['boxscore']['teams'][0]['statistics'][1]['displayValue'] = '30';

        app(FeedSynchronizer::class)->sync($feed);

        $this->assertDatabaseMissing('game_events', ['text' => 'Linha que não deve entrar.']);
        $this->assertSame(9, $game->fresh()->stats['home']['shots']);

        $this->put(route('admin.games.feed.update', $game), ['interval_seconds' => 45])
            ->assertSessionHasErrors('interval_seconds');
    }

    public function test_a_lance_the_narrator_types_leaves_the_sources_score_alone(): void
    {
        // The feed keeps the score but not the lances: the narrator writes those.
        $game = Game::factory()->create();
        $feed = $game->feed()->create([
            'provider' => 'espn', 'external_id' => '9001', 'options' => ['events' => false, 'narration' => false],
        ]);

        app(FeedSynchronizer::class)->sync($feed, new MatchSnapshot(
            externalId: '9001',
            home: new TeamData('h', $game->homeTeam->name, $game->homeTeam->short_name),
            away: new TeamData('a', $game->awayTeam->name, $game->awayTeam->short_name),
            status: GameStatus::FirstHalf,
            minute: 30,
            homeScore: 2,
            awayScore: 1,
        ));
        $this->assertSame([2, 1], [$game->refresh()->home_score, $game->away_score]);

        $this->actingAs(User::factory()->create());
        $this->post(route('admin.games.events.store', $game), ['type' => 'comment', 'text' => 'Bola na trave!'])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.games.events.store', $game), ['type' => 'yellow_card', 'team_id' => $game->home_team_id])
            ->assertSessionHasNoErrors();
        $card = $game->events()->where('type', EventType::YellowCard)->sole();
        $this->put(route('admin.games.events.update', [$game, $card]), ['type' => 'red_card', 'team_id' => $game->home_team_id])
            ->assertSessionHasNoErrors();
        $this->delete(route('admin.games.events.destroy', [$game, $card]))->assertSessionHasNoErrors();

        $this->assertSame([2, 1], [$game->refresh()->home_score, $game->away_score]);
    }

    public function test_the_scheduler_only_pulls_feeds_that_are_due(): void
    {
        $game = $this->import();
        $game->feed->update(['next_sync_at' => now()->addMinute()]);

        $this->artisan('feeds:sync')->assertSuccessful();
        Http::assertSentCount(1); // only the import's own read

        $game->feed->update(['next_sync_at' => now()->subSecond()]);
        $this->artisan('feeds:sync')->assertSuccessful();
        Http::assertSentCount(2);

        $events = collect(app(Schedule::class)->events())->map->command;
        $this->assertTrue($events->contains(fn ($command) => str_contains((string) $command, 'feeds:sync')));
    }

    public function test_failures_are_reported_and_back_off(): void
    {
        $game = $this->import();
        $this->summaryStatus = 503;

        $this->artisan('feeds:sync', ['--game' => $game->id])->assertSuccessful();

        $feed = $game->feed->fresh();
        $this->assertSame(1, $feed->failures);
        $this->assertStringContainsString('503', $feed->last_error);
        $this->assertTrue($feed->next_sync_at->isFuture());
        $this->assertTrue($feed->enabled);
    }

    public function test_a_finished_match_gets_one_last_pass_then_the_feed_rests(): void
    {
        $game = $this->import();
        $this->summary['header']['competitions'][0]['status'] = ['type' => ['name' => 'STATUS_FULL_TIME', 'state' => 'post']];

        $sync = app(FeedSynchronizer::class);
        $sync->sync($game->feed->fresh());
        $this->assertSame(GameStatus::Finished, $game->fresh()->status);
        $this->assertTrue($game->feed->fresh()->enabled);

        $sync->sync($game->feed->fresh());
        $this->assertFalse($game->feed->fresh()->enabled);
    }

    public function test_a_pasted_link_connects_an_existing_match(): void
    {
        $game = Game::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.feed.store', $game), ['url' => 'https://example.com/jogo/1'])
            ->assertSessionHasErrors('url');

        $this->post(route('admin.games.feed.store', $game), [
            'url' => 'https://www.espn.com.br/futebol/partida/_/jogoId/9001/alvorada-porto-sul',
        ])->assertSessionHasNoErrors();

        $feed = $game->feed()->sole();
        $this->assertSame('espn', $feed->provider);
        $this->assertSame('9001', $feed->external_id);
        $this->assertSame('espn:100', $game->homeTeam->fresh()->external_id);
        $this->assertTrue($game->events()->where('type', EventType::Goal)->exists());

        $this->get(route('admin.games.live', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('feed.provider', 'espn')
                ->where('feed.enabled', true)
                ->has('feedOptions', count(GameFeed::OPTIONS)));

        $this->delete(route('admin.games.feed.destroy', $game))->assertSessionHasNoErrors();
        $this->assertNull($game->feed()->first());
        $this->assertTrue($game->events()->where('source', 'espn')->exists());
    }

    public function test_ge_pages_are_read_from_the_data_they_embed(): void
    {
        Http::fake(['ge.globo.com/*' => Http::response($this->gePage())]);
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.import.store'), [
            'url' => 'https://ge.globo.com/pr/futebol/brasileirao-serie-a/jogo/02-12-2026/alvorada-porto-sul.ghtml',
        ])->assertSessionHasNoErrors();

        $game = Game::query()->with('homeTeam')->sole();
        $this->assertSame('ge', $game->feed->provider);
        $this->assertSame('Alvorada FC', $game->homeTeam->name);
        $this->assertSame(GameStatus::SecondHalf, $game->status);
        $this->assertSame([2, 1], [$game->home_score, $game->away_score]);
        $this->assertSame('2026-12-02 22:30:00', $game->kickoff_at->format('Y-m-d H:i:s'));
        $this->assertSame(60, $game->stats['home']['possession']);

        $goal = $game->events()->where('type', EventType::Goal)->sole();
        $this->assertSame(65, $goal->minute);
        $this->assertSame(GameStatus::SecondHalf, $goal->period);
        $this->assertSame('Atacante Um', $goal->player->name);

        $sub = $game->events()->where('type', EventType::Substitution)->sole();
        $this->assertStringContainsString('entra Novato Silva, sai Atacante Dois', $sub->text);

        $this->assertDatabaseHas('game_events', ['game_id' => $game->id, 'type' => 'comment', 'text' => 'Pressão do Alvorada!']);
        $this->assertDatabaseMissing('game_events', ['text' => 'Resumo automático.']);
    }

    public function test_uol_pages_are_read_from_the_data_they_embed(): void
    {
        Http::fake(['placar.uol.com.br/*' => Http::response($this->uolPage())]);
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.import.store'), [
            'url' => 'https://placar.uol.com.br/esporte/futebol/brasileirao/2026/12/02/alvorada-x-porto-sul.htm',
        ])->assertSessionHasNoErrors();

        $game = Game::query()->sole();
        $this->assertSame('uol', $game->feed->provider);
        $this->assertSame(GameStatus::FirstHalf, $game->status);
        $this->assertSame([1, 0], [$game->home_score, $game->away_score]);
        $this->assertSame('Rodada 5', $game->round);
        $this->assertSame('4-4-2', $game->home_formation);

        $goal = $game->events()->where('type', EventType::Goal)->sole();
        $this->assertSame('GOOOL DO ALVORADA!', $goal->text);
        $this->assertSame(12, $goal->minute);

        $this->assertDatabaseHas('game_events', ['game_id' => $game->id, 'type' => 'yellow_card', 'text' => 'Cartão amarelo para Zagueiro Um.']);
        $this->assertDatabaseHas('game_events', ['game_id' => $game->id, 'type' => 'comment', 'text' => 'Bola rolando!']);
    }

    public function test_a_club_imported_from_two_sites_stays_one_team(): void
    {
        $this->import();
        Http::fake(['ge.globo.com/*' => Http::response($this->gePage())]);

        $this->actingAs(User::factory()->create())->post(route('admin.games.import.store'), [
            'url' => 'https://ge.globo.com/pr/futebol/brasileirao-serie-a/jogo/02-12-2026/alvorada-porto-sul.ghtml',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Team::count());
        // Same shirt and a shared name: "Atacante Um" on both sites is one player.
        $home = Team::query()->where('name', 'Alvorada FC')->sole();
        $this->assertSame(1, $home->players()->where('name', 'Atacante Um')->count());
        $this->assertSame(14, $home->players()->count()); // 13 from ESPN + the ge-only sub
    }

    public function test_only_schedulers_import_and_only_narrators_drive_the_feed(): void
    {
        $game = $this->import();

        $narrator = User::factory()->withPermissions(['narrate'])->create();
        $this->actingAs($narrator)->get(route('admin.games.import'))->assertForbidden();
        $this->actingAs($narrator)->post(route('admin.games.feed.sync', $game))->assertSessionHasNoErrors();

        $scheduler = User::factory()->withPermissions(['manage_games'])->create();
        $this->actingAs($scheduler)->post(route('admin.games.feed.sync', $game))->assertForbidden();
    }

    public function test_importing_sends_a_scheduler_back_to_the_list(): void
    {
        $import = fn () => $this->post(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1']);

        // The live screen is the narrator's: sending a scheduler there ends on a 403 page.
        $this->actingAs(User::factory()->withPermissions(['manage_games'])->create());
        $import()->assertRedirect(route('admin.games.index'));
        $game = Game::query()->sole();
        // Importing the same match again finds it and lands in the same place.
        $import()->assertRedirect(route('admin.games.index'));

        $this->actingAs(User::factory()->withPermissions(['manage_games', 'narrate'])->create());
        $import()->assertRedirect(route('admin.games.live', $game));
    }

    private function import(): Game
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.games.import.store'), ['external_id' => '9001', 'league' => 'bra.1'])
            ->assertSessionHasNoErrors();

        return Game::query()->with('feed')->sole();
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return array<string, mixed> */
    private function espnScoreboard(): array
    {
        return ['events' => [[
            'id' => '9001',
            'date' => '2026-12-02T22:30Z',
            'status' => ['type' => ['state' => 'in', 'shortDetail' => "60'"]],
            'competitions' => [[
                'venue' => ['fullName' => 'Estádio Central'],
                'competitors' => $this->espnSummary()['header']['competitions'][0]['competitors'],
            ]],
        ]]];
    }

    /** @return array<string, mixed> */
    private function espnSummary(): array
    {
        $roster = function (string $side, string $prefix): array {
            $positions = ['Goalkeeper', ...array_fill(0, 4, 'Defender'), ...array_fill(0, 3, 'Midfielder'), ...array_fill(0, 3, 'Forward')];
            $names = ['Goleiro', 'Zagueiro Um', 'Zagueiro Dois', 'Lateral Um', 'Lateral Dois', 'Meia Um', 'Meia Dois', 'Meia Três', 'Atacante Um', 'Atacante Dois', 'Atacante Três'];
            $entries = [];
            foreach ($positions as $i => $position) {
                $entries[] = [
                    'starter' => true, 'jersey' => (string) ($i + 1), 'formationPlace' => (string) ($i + 1),
                    'position' => ['name' => $position], 'athlete' => ['id' => $prefix.($i + 1), 'displayName' => $names[$i]],
                ];
            }
            foreach ([12, 13] as $n) {
                $entries[] = [
                    'starter' => false, 'jersey' => (string) $n, 'position' => ['name' => 'Substitute'],
                    'athlete' => ['id' => $prefix.$n, 'displayName' => "Reserva {$n}"],
                ];
            }

            return ['homeAway' => $side, 'formation' => '4-3-3', 'roster' => $entries];
        };

        return [
            'header' => [
                'league' => ['slug' => 'bra.1', 'name' => 'Campeonato Brasileiro'],
                'competitions' => [[
                    'date' => '2026-12-02T22:30Z',
                    'status' => ['type' => ['name' => 'STATUS_SECOND_HALF', 'state' => 'in'], 'period' => 2, 'displayClock' => "61'"],
                    'competitors' => [
                        ['homeAway' => 'home', 'score' => '1', 'team' => [
                            'id' => '100', 'displayName' => 'Alvorada FC', 'abbreviation' => 'ALV',
                            'color' => '0A7A3D', 'alternateColor' => 'ffffff', 'logos' => [['href' => 'https://example.test/alv.png']],
                        ]],
                        ['homeAway' => 'away', 'score' => '0', 'team' => [
                            'id' => '200', 'displayName' => 'Porto Sul', 'abbreviation' => 'POR', 'color' => '1d4ed8',
                        ]],
                    ],
                ]],
            ],
            'gameInfo' => ['venue' => ['fullName' => 'Estádio Central'], 'officials' => [['displayName' => 'Ana Árbitra']]],
            'rosters' => [$roster('home', '1'), $roster('away', '2')],
            'keyEvents' => [
                ['id' => 'k1', 'type' => ['type' => 'kickoff'], 'period' => ['number' => 1], 'clock' => ['displayValue' => ''], 'wallclock' => now()->subMinutes(75)->toIso8601String()],
                ['id' => 'k2', 'type' => ['type' => 'halftime'], 'period' => ['number' => 1], 'clock' => ['displayValue' => "45'+2'"], 'text' => 'Fim do primeiro tempo.'],
                ['id' => 'k3', 'type' => ['type' => 'start-2nd-half'], 'period' => ['number' => 2], 'clock' => ['displayValue' => "45'"], 'wallclock' => now()->subMinutes(15)->subSeconds(30)->toIso8601String()],
                ['id' => 'g1', 'type' => ['type' => 'goal'], 'period' => ['number' => 1], 'clock' => ['displayValue' => "23'"], 'team' => ['id' => '100'],
                    'text' => 'Gol! Alvorada 1, Porto Sul 0.', 'participants' => [['athlete' => ['id' => '19', 'displayName' => 'Atacante Um']], ['athlete' => ['id' => '16', 'displayName' => 'Meia Um']]]],
                ['id' => 'y1', 'type' => ['type' => 'yellow-card'], 'period' => ['number' => 2], 'clock' => ['displayValue' => "50'"], 'team' => ['id' => '200'],
                    'text' => 'Cartão amarelo.', 'participants' => [['athlete' => ['id' => '22', 'displayName' => 'Zagueiro Um']]]],
            ],
            'commentary' => [
                ['sequence' => 1, 'time' => ['displayValue' => "10'"], 'text' => 'Chute de fora da área.',
                    'play' => ['id' => 'p1', 'type' => ['type' => 'shot-off-target'], 'period' => ['number' => 1], 'team' => ['displayName' => 'Alvorada FC']]],
                ['sequence' => 2, 'time' => ['displayValue' => "23'"], 'text' => 'Gol repetido na narração.',
                    'play' => ['id' => 'g1', 'type' => ['type' => 'goal'], 'period' => ['number' => 1]]],
                ['sequence' => 3, 'time' => ['displayValue' => "30'"], 'text' => 'Bom momento do Porto Sul.'],
            ],
            'boxscore' => ['teams' => [
                ['homeAway' => 'home', 'statistics' => [['name' => 'possessionPct', 'displayValue' => '55.4'], ['name' => 'totalShots', 'displayValue' => '9']]],
                ['homeAway' => 'away', 'statistics' => [['name' => 'possessionPct', 'displayValue' => '44.6'], ['name' => 'totalShots', 'displayValue' => '4']]],
            ]],
        ];
    }

    private function gePage(): string
    {
        $player = fn (string $slug, string $name, int $number, string $position) => [
            'slug' => $slug, 'popularName' => $name, 'shirtNumber' => (string) $number, 'position' => ['initials' => $position],
        ];
        $eleven = fn (string $p) => [
            $player("{$p}-gol", 'Goleiro', 1, 'GOL'), $player("{$p}-z1", 'Zagueiro Um', 2, 'ZAG'), $player("{$p}-z2", 'Zagueiro Dois', 3, 'ZAG'),
            $player("{$p}-l1", 'Lateral Um', 4, 'LAD'), $player("{$p}-l2", 'Lateral Dois', 5, 'LAE'), $player("{$p}-m1", 'Meia Um', 6, 'VOL'),
            $player("{$p}-m2", 'Meia Dois', 7, 'MEI'), $player("{$p}-m3", 'Meia Três', 8, 'MEI'), $player("{$p}-a1", 'Atacante Um', 9, 'ATA'),
            $player("{$p}-a2", 'Atacante Dois', 10, 'ATA'), $player("{$p}-a3", 'Atacante Três', 11, 'ATA'),
        ];

        $transmission = [
            'period' => ['id' => 'SEGUNDO_TEMPO'],
            'timerStatus' => 'RODANDO',
            'match' => [
                'homeTeam' => ['id' => 1, 'popularName' => 'Alvorada FC', 'abbreviation' => 'ALV', 'colors' => ['primary' => '#0a7a3d', 'secondary' => '#ffffff']],
                'awayTeam' => ['id' => 2, 'popularName' => 'Porto Sul', 'abbreviation' => 'POR', 'colors' => ['primary' => '#1d4ed8']],
                'scoreboard' => ['home' => 2, 'away' => 1],
                'startDate' => '2026-12-02', 'startHour' => '19:30:00',
                'location' => ['popularName' => 'Estádio Central'],
                'phase' => ['championshipEdition' => ['championship' => ['name' => 'Campeonato Brasileiro']]],
                'squads' => [
                    'homeTeam' => ['formation' => '4-3-3', 'lineUp' => $eleven('h'), 'bench' => [$player('h-r1', 'Novato Silva', 12, 'ATA')]],
                    'awayTeam' => ['formation' => '4-3-3', 'lineUp' => $eleven('w'), 'bench' => []],
                ],
            ],
        ];

        // Newest first, like the site.
        $plays = [
            ['id' => 'p4', 'playType' => ['id' => 'SUMMARY_AUTOMATIC'], 'period' => ['id' => 'SEGUNDO_TEMPO'], 'moment' => '21:00', 'title' => '', 'body' => ['blocks' => [['text' => 'Resumo automático.']]], 'details' => []],
            ['id' => 'p3', 'playType' => ['id' => 'SUBSTITUTION'], 'period' => ['id' => 'SEGUNDO_TEMPO'], 'moment' => '20:10', 'title' => '', 'body' => ['blocks' => [['text' => 'Sai: Atacante Dois Entra: Novato Silva']]],
                'details' => ['team' => ['id' => 1], 'comingIn' => ['slug' => 'h-r1', 'popularName' => 'Novato Silva'], 'leaving' => ['slug' => 'h-a2', 'popularName' => 'Atacante Dois']]],
            ['id' => 'p2', 'playType' => ['id' => 'GOAL'], 'period' => ['id' => 'SEGUNDO_TEMPO'], 'moment' => '19:20', 'title' => 'Gol do Alvorada!', 'body' => ['blocks' => [['text' => 'Gol de Atacante Um!']]],
                'details' => ['kind' => 'REGULAR_GOAL', 'team' => ['id' => 1], 'athlete' => ['slug' => 'h-a1', 'popularName' => 'Atacante Um', 'shirtNumber' => '9']]],
            ['id' => 'p1', 'playType' => ['id' => 'NORMAL'], 'period' => ['id' => 'PRIMEIRO_TEMPO'], 'moment' => '10:05', 'title' => '', 'body' => ['blocks' => [['text' => 'Pressão do Alvorada!']]], 'details' => []],
        ];

        $statistics = [
            'homeTeam' => ['ballPossession' => ['total' => 60], 'goalFinish' => ['total' => 5], 'wrongFinish' => ['total' => 4], 'cornerKick' => ['total' => 3]],
            'awayTeam' => ['ballPossession' => ['total' => 40], 'goalFinish' => ['total' => 2], 'wrongFinish' => ['total' => 1]],
        ];

        $json = fn (mixed $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return '<html><head><script>var x = {a: 1};</script><script>window.trv2 = {'
            ."\n      transmission: ".$json($transmission).','
            ."\n      plays: Array.from(".$json($plays).'),'
            ."\n      statistics: ".$json($statistics).','
            ."\n    };</script></head><body></body></html>";
    }

    private function uolPage(): string
    {
        $players = [];
        $lineup = ['home' => [], 'away' => []];
        $positions = ['goalkeeper', 'center-back', 'center-back', 'right-back', 'left-back', 'midfielder', 'midfielder', 'defensive-midfielder', 'left-midfielder', 'forward', 'forward'];
        foreach (['home' => 1000, 'away' => 2000] as $side => $base) {
            foreach ($positions as $i => $position) {
                $id = $base + $i + 1;
                $players[(string) $id] = ['nickname' => $i === 1 ? 'Zagueiro Um' : "Jogador {$id}", 'position' => $position, 'jerseyNumber' => $i + 1, 'hasStarted' => true];
                $lineup[$side][] = $id;
            }
            $players[(string) ($base + 50)] = ['nickname' => "Reserva {$base}", 'position' => 'forward', 'jerseyNumber' => 20, 'hasStarted' => false];
            $lineup[$side][] = $base + 50;
        }

        $state = [
            'football-scoreboard' => [
                'matchId' => 77,
                'teams' => ['home' => ['id' => 10, 'name' => 'Alvorada FC', 'acronym' => 'ALV'], 'away' => ['id' => 20, 'name' => 'Porto Sul', 'acronym' => 'POR']],
                'players' => $players,
                'lineup' => $lineup,
                'goals' => [['id' => 501, 'teamId' => 10, 'timeInSeconds' => 690, 'gameTime' => 'first-half', 'ownGoal' => false, 'playerId' => 1010]],
                'cards' => [['id' => 601, 'teamId' => 20, 'timeInSeconds' => 900, 'gameTime' => 'first-half', 'playerId' => 2002, 'card' => 'yellow', 'recipient' => 'player']],
                'substitutions' => [],
                'rawReferees' => [['name' => 'Ana Árbitra', 'position' => 0]],
            ],
            'football-scoreboard-timeline' => [
                'latestTimePlayInMinutes' => 20,
                'timeline' => [
                    ['id' => 'card-601', 'narrationType' => 'card', 'gameTime' => 'first-half', 'timePlayInSeconds' => 900, 'text' => 'Cartão amarelo para Zagueiro Um.'],
                    ['id' => 'goal-9', 'narrationType' => 'goal', 'gameTime' => 'first-half', 'timePlayInSeconds' => 700, 'text' => 'GOOOL DO ALVORADA!'],
                    ['id' => 'narration-1', 'narrationType' => 'narration', 'gameTime' => 'first-half', 'timePlayInSeconds' => 5, 'text' => 'Bola rolando!'],
                ],
            ],
            'football-match-77' => [
                'status' => 'first-half', 'date' => '2026-12-02', 'hour' => '19h30', 'round' => 5, 'stadium' => 'Estádio Central',
                'championship' => ['name' => 'Brasileirão'],
                'score' => ['goals' => ['home' => 1, 'away' => 0]],
            ],
        ];

        return '<html><body><script id="VUELAND_STATE" type="application/json">'
            .json_encode($state, JSON_UNESCAPED_UNICODE).'</script></body></html>';
    }
}
