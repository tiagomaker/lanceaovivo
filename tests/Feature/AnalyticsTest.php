<?php

namespace Tests\Feature;

use App\Analytics\Dashboard;
use App\Analytics\Recorder;
use App\Events\GameInteractionsUpdated;
use App\Events\GameSummaryUpdated;
use App\Events\GameUpdated;
use App\Models\Channel;
use App\Models\Game;
use App\Models\GameVote;
use App\Models\Player;
use App\Models\User;
use App\Support\Hosted;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([GameUpdated::class, GameSummaryUpdated::class, GameInteractionsUpdated::class]);
        config(['push.public_key' => null, 'push.private_key' => null]);
    }

    private function asVisitor(string $letter): static
    {
        return $this->withCookie(Visitor::COOKIE, str_repeat($letter, 32))
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148');
    }

    /** The background refresh a live match page does every few seconds. */
    private function poll(Game $game, string $letter): void
    {
        $version = $this->asVisitor($letter)->get($game->publicUrl(false))->viewData('page')['version'];

        $this->asVisitor($letter)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'Game',
            'X-Inertia-Partial-Data' => 'game',
        ])->get($game->publicUrl(false))->assertOk();
        $this->flushHeaders();
    }

    public function test_opened_pages_are_counted_and_live_refreshes_only_keep_people_online(): void
    {
        $game = Game::factory()->live()->create();

        $this->asVisitor('a')->withHeader('Referer', 'https://www.google.com/')->get(route('home'))->assertOk();
        $this->asVisitor('a')->get($game->publicUrl(false))->assertOk();
        $this->asVisitor('b')->get($game->publicUrl(false))->assertOk();

        $this->assertSame(1, (int) DB::table('analytics_hourly')->where('page', 'home')->value('views'));
        $this->assertSame(2, (int) DB::table('analytics_hourly')->where('page', "game:{$game->id}")->value('views'));
        $this->assertSame(2, DB::table('analytics_visitors')->count());
        $this->assertSame('google', DB::table('analytics_visitors')->where('first_page', 'home')->value('source'));
        $this->assertSame('mobile', DB::table('analytics_visitors')->value('device'));
        $this->assertSame(2, DB::table('analytics_page_visitors')->where('page', "game:{$game->id}")->count());
        $this->assertSame(2, DB::table('analytics_presence')->where('page', "game:{$game->id}")->count());

        // poll() opens the page once more (3 views), then refreshes it: the refresh is not a view.
        $this->travel(2)->minutes();
        $this->poll($game, 'b');
        $this->assertSame(3, (int) DB::table('analytics_hourly')->where('page', "game:{$game->id}")->value('views'));
        $this->assertSame(2, DB::table('analytics_page_visitors')->where('page', "game:{$game->id}")->count());

        // Later, only the refreshes keep "b" online.
        $this->travel(4)->minutes();
        $this->poll($game, 'b');
        $this->travel(4)->minutes();
        $this->assertSame(1, app(Recorder::class)->snapshotOnline());
    }

    public function test_robots_link_previews_and_people_logged_in_are_left_out(): void
    {
        $game = Game::factory()->live()->create();

        $this->withHeader('User-Agent', 'WhatsApp/2.23.20.0')->get($game->publicUrl(false))->assertOk();
        $this->withHeader('User-Agent', 'Googlebot/2.1 (+http://www.google.com/bot.html)')->get(route('home'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('home'))->assertOk();

        $this->assertSame(0, DB::table('analytics_hourly')->count());
        $this->assertSame(0, DB::table('analytics_presence')->count());
    }

    public function test_the_site_master_sees_audience_polls_and_the_man_of_the_match(): void
    {
        $game = Game::factory()->live()->create();
        $player = Player::factory()->create(['team_id' => $game->home_team_id, 'name' => 'Arrascaeta']);
        $this->asVisitor('a')->get($game->publicUrl(false));
        $this->asVisitor('b')->get($game->publicUrl(false));
        foreach (['a' => 'home', 'b' => 'home', 'c' => 'away'] as $voter => $choice) {
            GameVote::create(['game_id' => $game->id, 'kind' => GameVote::WINNER, 'choice' => $choice, 'voter' => str_repeat($voter, 64)]);
        }
        GameVote::create(['game_id' => $game->id, 'kind' => GameVote::MVP, 'choice' => (string) $player->id, 'voter' => str_repeat('a', 64)]);
        app(Recorder::class)->snapshotOnline();

        $master = User::factory()->create(['is_master' => true]);
        $this->actingAs($master)->get(route('admin.analytics'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Analytics')
                ->where('stats.online.now', 2)
                ->where('stats.online.peak_today', 2)
                ->where('stats.online.pages.0.page', "game:{$game->id}")
                ->where('stats.totals.views_today', 2)
                ->where('stats.totals.visitors_today', 2)
                ->where('stats.totals.winner_votes_total', 3)
                ->where('stats.totals.mvp_votes_today', 1)
                ->where('stats.games.0.id', $game->id)
                ->where('stats.games.0.online', 2)
                ->where('stats.games.0.visitors', 2)
                ->where('stats.games.0.winner', ['home' => 2, 'draw' => 0, 'away' => 1])
                ->where('stats.games.0.mvp.top.0.name', 'Arrascaeta')
                ->where('stats.devices.mobile', 2)
                ->has('stats.hourly', 24)
                ->has('stats.daily', 30));

        // Cached for a minute: a new visit shows on the next build.
        auth()->logout();
        $this->asVisitor('c')->get($game->publicUrl(false));
        $this->actingAs($master)->get(route('admin.analytics'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.online.now', 2));
        Dashboard::forget();
        $this->actingAs($master)->get(route('admin.analytics'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.online.now', 3));
    }

    public function test_only_the_site_master_can_open_it(): void
    {
        $channel = Channel::factory()->create();

        $this->actingAs(User::factory()->create(['permissions' => ['view_games', 'narrate']]))
            ->get(route('admin.analytics'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_master' => true, 'channel_id' => $channel->id]))
            ->get($this->hosted('/admin/analytics'))->assertForbidden();
    }

    private function hosted(string $path): string
    {
        $base = (string) config('app.url');

        return str_replace((string) parse_url($base, PHP_URL_HOST), Hosted::domain(), rtrim($base, '/')).$path;
    }

    public function test_old_detail_is_pruned_and_page_views_are_kept(): void
    {
        $game = Game::factory()->live()->create();
        $this->asVisitor('a')->get($game->publicUrl(false));

        $this->travel(2)->days();
        app(Recorder::class)->prune();

        $this->assertSame(0, DB::table('analytics_presence')->count());
        $this->assertSame(1, DB::table('analytics_hourly')->count());
        $this->assertSame(1, DB::table('analytics_visitors')->count());
    }
}
