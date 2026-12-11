<?php

namespace Tests\Feature;

use App\Feeds\AutoImporter;
use App\Models\AutoImport;
use App\Models\Channel;
use App\Models\Game;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutoImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<int, array<string, mixed>>> Fixture lists by league slug. */
    private array $fixtures = [];

    /** @var array<int, string> Matches whose summary fails. */
    private array $broken = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();

        // Like the file cache in production, which stores serialized values and restores no objects.
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if (preg_match('#/soccer/([^/]+)/scoreboard#', $path, $m)) {
                return Http::response(['events' => $this->fixtures[$m[1]] ?? []]);
            }
            if (str_contains($path, '/roster')) {
                return Http::response(['athletes' => []]);
            }
            if (str_contains($path, '/summary')) {
                $id = (string) $request['event'];

                return in_array($id, $this->broken, true)
                    ? Http::response('oops', 500)
                    : Http::response($this->summary($id));
            }

            return Http::response('', 404);
        });
    }

    private function master(): User
    {
        return User::factory()->master()->create();
    }

    /** @param  array<string, mixed>  $overrides */
    private function event(string $id, string $home, string $away, array $overrides = []): array
    {
        [$homeId, $awayId] = [$overrides['home_id'] ?? "h{$id}", $overrides['away_id'] ?? "a{$id}"];

        return [
            'id' => $id,
            'date' => ($overrides['date'] ?? now()->addHours(3))->toIso8601ZuluString(),
            'status' => ['type' => ['state' => $overrides['state'] ?? 'pre', 'shortDetail' => '']],
            'competitions' => [[
                'competitors' => [
                    ['homeAway' => 'home', 'team' => ['id' => $homeId, 'displayName' => $home, 'abbreviation' => strtoupper(substr($home, 0, 3))]],
                    ['homeAway' => 'away', 'team' => ['id' => $awayId, 'displayName' => $away, 'abbreviation' => strtoupper(substr($away, 0, 3))]],
                ],
            ]],
        ];
    }

    /** The match page a source returns for an event on the fixture lists. */
    private function summary(string $id): array
    {
        $event = collect($this->fixtures)->flatten(1)->firstWhere('id', $id);

        return [
            'header' => [
                'league' => ['slug' => 'bra.1', 'name' => 'Campeonato Brasileiro'],
                'competitions' => [[
                    'date' => $event['date'],
                    'status' => ['type' => ['name' => 'STATUS_SCHEDULED', 'state' => 'pre']],
                    'competitors' => $event['competitions'][0]['competitors'],
                ]],
            ],
        ];
    }

    /** @param  array<int, string>  $leagues */
    private function enable(array $leagues, int $days = 1): void
    {
        AutoImporter::save(['enabled' => true, 'leagues' => $leagues, 'days' => $days]);
    }

    public function test_only_the_site_master_opens_the_screen(): void
    {
        $this->actingAs($this->master())
            ->get(route('admin.auto-import.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/AutoImport')
                ->where('settings.enabled', false)
                ->where('settings.days', 1)
                ->where('settings.leagues', config('feeds.auto_import.defaults'))
                ->where('groups.0.title', 'Brasil')
                ->where('groups.2.competitions.0', ['value' => 'selecao', 'label' => 'Seleção Brasileira (todos os jogos)'])
                ->where('last_run', null));

        $this->actingAs(User::factory()->create())->get(route('admin.auto-import.index'))->assertForbidden();

        $channelMaster = User::factory()->create(['is_master' => true, 'channel_id' => Channel::factory()->create()->id]);
        $hosted = str_replace((string) parse_url((string) config('app.url'), PHP_URL_HOST), Hosted::domain(), route('admin.auto-import.update'));
        $this->actingAs($channelMaster)->put($hosted, ['enabled' => true, 'leagues' => ['bra.1'], 'days' => 1])->assertForbidden();
        $this->assertFalse(AutoImporter::settings()['enabled']);
    }

    public function test_the_master_switches_it_on_with_the_chosen_competitions(): void
    {
        $this->actingAs($this->master());

        $this->put(route('admin.auto-import.update'), ['enabled' => true, 'leagues' => [], 'days' => 1])
            ->assertSessionHasErrors('leagues');
        $this->put(route('admin.auto-import.update'), ['enabled' => true, 'leagues' => ['bra.1', 'nope'], 'days' => 1])
            ->assertSessionHasErrors('leagues.1');

        $this->put(route('admin.auto-import.update'), ['enabled' => true, 'leagues' => ['bra.1', 'selecao'], 'days' => 2])
            ->assertSessionHasNoErrors();

        $this->assertSame(['enabled' => true, 'leagues' => ['bra.1', 'selecao'], 'days' => 2], AutoImporter::settings());
    }

    public function test_upcoming_matches_are_imported_with_automatic_narration_once(): void
    {
        $this->fixtures['bra.1'] = [
            $this->event('501', 'Alvorada FC', 'Porto Sul'),
            $this->event('502', 'Vila Nova Azul', 'Serra Alta', ['state' => 'post', 'date' => now()->subHours(4)]),
        ];
        $this->enable(['bra.1'], days: 0);

        $result = app(AutoImporter::class)->run(10, 60);

        $this->assertSame(['found' => 1, 'imported' => 1, 'failed' => 0, 'pending' => 0, 'errors' => []], $result);

        $game = Game::query()->with('homeTeam', 'feed')->sole();
        $this->assertNull($game->channel_id);
        $this->assertSame('Alvorada FC', $game->homeTeam->name);
        $this->assertTrue($game->feed->enabled);
        $this->assertSame('501', $game->feed->external_id);

        $record = AutoImport::query()->sole();
        $this->assertSame([AutoImport::IMPORTED, $game->id, 1], [$record->status, $record->game_id, $record->attempts]);

        // Found again on the next search: left alone. Deleted by the master: not brought back.
        Cache::flush();
        $this->assertSame(0, app(AutoImporter::class)->run(10, 60)['imported']);
        $game->delete();
        $this->assertSame(0, app(AutoImporter::class)->run(10, 60)['imported']);
        $this->assertSame(0, Game::query()->count());

        $this->actingAs($this->master())->get(route('admin.auto-import.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('recent.0.match', 'Alvorada FC x Porto Sul')
                ->where('recent.0.status', 'deleted')
                ->where('last_run.found', 1));
    }

    public function test_a_match_already_imported_by_hand_is_not_imported_again(): void
    {
        $this->fixtures['bra.1'] = [$this->event('501', 'Alvorada FC', 'Porto Sul')];
        $this->actingAs($this->master())->post(route('admin.games.import.store'), ['external_id' => '501', 'league' => 'bra.1']);
        $this->enable(['bra.1']);

        $this->assertSame(0, app(AutoImporter::class)->run(10, 60)['imported']);
        $this->assertSame(1, Game::query()->count());
    }

    public function test_the_national_team_comes_in_from_every_competition_and_no_one_else(): void
    {
        $this->fixtures['fifa.friendly'] = [
            $this->event('601', 'Brasil', 'Japão', ['home_id' => '205']),
            $this->event('602', 'Peru', 'Panamá'),
        ];
        $this->fixtures['fifa.worldq.conmebol'] = [$this->event('603', 'Bolívia', 'Brasil', ['away_id' => '205'])];
        $this->enable(['selecao']);

        $result = app(AutoImporter::class)->run(10, 60);

        $this->assertSame(2, $result['imported']);
        $this->assertEqualsCanonicalizing(['601', '603'], AutoImport::query()->pluck('external_id')->all());

        // Today and tomorrow, in each competition the team plays.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fifa.world/scoreboard'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'conmebol.america/scoreboard')
            && $r['dates'] === now(config('lanceaovivo.timezone'))->addDay()->format('Ymd'));
    }

    public function test_a_turn_imports_a_few_soonest_first_and_leaves_the_rest_for_later(): void
    {
        $this->fixtures['eng.1'] = [
            $this->event('701', 'Late United', 'Night City', ['date' => now()->addHours(9)]),
            $this->event('702', 'Early Rovers', 'Dawn Town', ['date' => now()->addHours(1)]),
            $this->event('703', 'Noon Athletic', 'Midday FC', ['date' => now()->addHours(5)]),
        ];
        $this->enable(['eng.1']);

        $result = app(AutoImporter::class)->run(2, 60);

        $this->assertSame([3, 2, 1], [$result['found'], $result['imported'], $result['pending']]);
        $this->assertEqualsCanonicalizing(['702', '703'], AutoImport::query()->pluck('external_id')->all());

        $this->assertSame(1, app(AutoImporter::class)->run(2, 60)['imported']);
        $this->assertSame(3, Game::query()->count());
    }

    public function test_a_failed_import_is_tried_again_later_but_not_forever(): void
    {
        $this->fixtures['bra.1'] = [$this->event('801', 'Alvorada FC', 'Porto Sul')];
        $this->broken = ['801'];
        $this->enable(['bra.1']);

        $this->assertSame(1, app(AutoImporter::class)->run(10, 60)['failed']);
        $record = AutoImport::query()->sole();
        $this->assertSame([AutoImport::FAILED, 1], [$record->status, $record->attempts]);
        $this->assertNotNull($record->error);

        // Not again right away...
        $this->assertSame(0, app(AutoImporter::class)->run(10, 60)['failed']);

        // ...but a while later, until it works or the attempts run out.
        $this->travel(11)->minutes();
        $this->assertSame(1, app(AutoImporter::class)->run(10, 60)['failed']);
        $this->travel(11)->minutes();
        $this->broken = [];
        $this->assertSame(1, app(AutoImporter::class)->run(10, 60)['imported']);
        $this->assertSame([AutoImport::IMPORTED, 3], [$record->refresh()->status, $record->attempts]);
    }

    public function test_nothing_happens_while_switched_off(): void
    {
        $this->fixtures['bra.1'] = [$this->event('501', 'Alvorada FC', 'Porto Sul')];
        AutoImporter::save(['enabled' => false, 'leagues' => ['bra.1'], 'days' => 1]);

        $this->assertSame(0, app(AutoImporter::class)->run(10, 60)['found']);
        $this->artisan('games:auto-import')->expectsOutputToContain('switched off')->assertSuccessful();
        Http::assertNothingSent();

        $this->actingAs($this->master())->post(route('admin.auto-import.run'))->assertSessionHasErrors('run');
    }

    public function test_search_now_reports_failed_source_lookups(): void
    {
        $this->enable(['bra.1']);
        $this->mock(AutoImporter::class)->shouldReceive('run')->once()->andReturn([
            'found' => 0, 'imported' => 0, 'failed' => 0, 'pending' => 0,
            'errors' => ['bra.1' => 'Timeout'],
        ]);

        $this->actingAs($this->master())->post(route('admin.auto-import.run'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', fn (string $message) => str_contains($message, '1 item com falha na consulta à fonte'));
    }

    public function test_search_now_and_the_command_import_right_away(): void
    {
        $this->fixtures['bra.1'] = [$this->event('501', 'Alvorada FC', 'Porto Sul')];
        $this->fixtures['eng.1'] = [$this->event('701', 'Early Rovers', 'Dawn Town')];
        $this->enable(['bra.1']);

        $this->actingAs($this->master())->post(route('admin.auto-import.run'))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, Game::query()->count());

        $this->enable(['eng.1']);
        $this->artisan('games:auto-import')->expectsOutputToContain('Early Rovers x Dawn Town (eng.1): imported')->assertSuccessful();
        $this->assertSame(2, Game::query()->count());
    }

    public function test_the_sites_traffic_runs_the_search_every_few_minutes(): void
    {
        config(['lanceaovivo.background_work.enabled' => true]);
        $this->fixtures['bra.1'] = [$this->event('501', 'Alvorada FC', 'Porto Sul')];
        $this->enable(['bra.1']);

        $this->get(route('home'))->assertOk();
        $this->assertSame(1, Game::query()->count());

        // The turn is taken: the next views leave the search alone for a while.
        $this->fixtures['bra.1'][] = $this->event('502', 'Vila Nova Azul', 'Serra Alta');
        Cache::forget('auto-import:listings:bra.1:'.now(config('lanceaovivo.timezone'))->format('Ymd'));
        $this->get(route('home'))->assertOk();
        $this->assertSame(1, Game::query()->count());
    }
}
