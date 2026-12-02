<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Feeds\Data\TeamData;
use App\Feeds\TeamResolver;
use App\Models\Channel;
use App\Models\Game;
use App\Models\Team;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_people_sign_up_a_channel_and_open_the_panel_after_confirming_their_email(): void
    {
        Notification::fake();

        $this->get($this->hosted('/cadastro'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('hosted/Register')->where('domain', Hosted::domain()));

        $this->post($this->hosted('/cadastro'), [
            'name' => 'Ana Souza',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'channel_name' => 'Várzea do Bairro',
            'channel_slug' => 'Varzea-do-Bairro',
        ])->assertRedirect(route('verification.notice'));

        $channel = Channel::query()->where('slug', 'varzea-do-bairro')->firstOrFail();
        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame($channel->id, $user->channel_id);
        $this->assertTrue($user->is_master);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get($this->hosted('/dashboard'))->assertRedirect(route('verification.notice'));

        $user->markEmailAsVerified();
        $this->actingAs($user->fresh());
        $this->get($this->hosted('/dashboard'))->assertRedirect(route('admin.games.index'));
        $this->get($this->hosted('/admin/jogos'))->assertOk();

        // The main site has no sign-up.
        $this->get($this->main('/cadastro'))->assertNotFound();
    }

    public function test_the_channel_address_must_be_valid_free_and_not_one_of_the_sites_own(): void
    {
        Channel::factory()->create(['slug' => 'ja-existe']);
        $form = fn (string $slug) => [
            'name' => 'Ana', 'email' => fake()->unique()->safeEmail(), 'password' => 'password',
            'password_confirmation' => 'password', 'channel_name' => 'Canal', 'channel_slug' => $slug,
        ];

        foreach (['login', 'dashboard', 'ja-existe', 'ab', '9times', 'com espaço', 'duplo--hifen'] as $slug) {
            $this->post($this->hosted('/cadastro'), $form($slug))->assertSessionHasErrors('channel_slug');
        }

        $this->assertSame(1, Channel::query()->count());
    }

    public function test_accounts_only_sign_in_on_the_domain_they_belong_to(): void
    {
        $main = User::factory()->create(['email' => 'main@example.com']);
        $member = $this->member(Channel::factory()->create(), ['email' => 'canal@example.com']);

        $this->post($this->hosted('/login'), ['email' => 'main@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post($this->main('/login'), ['email' => 'canal@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post($this->hosted('/login'), ['email' => 'canal@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member);

        // A session that somehow reaches the other domain is signed out.
        $this->get($this->main('/admin/jogos'))->assertRedirect('/login');
        $this->assertGuest();

        $this->post($this->main('/login'), ['email' => 'main@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($main);
    }

    public function test_a_channel_panel_only_reaches_its_own_teams_games_and_people(): void
    {
        [$a, $b] = Channel::factory()->count(2)->create();
        $owner = $this->member($a, ['is_master' => true]);
        $mine = $this->game($a);
        $theirs = $this->game($b);
        $mainGame = $this->game(null);

        $this->actingAs($owner)->get($this->hosted('/admin/jogos'))
            ->assertInertia(fn (Assert $page) => $page->has('games', 1)->where('games.0.id', $mine->id));

        $this->get($this->hosted("/admin/jogos/{$theirs->id}/ao-vivo"))->assertNotFound();
        $this->get($this->hosted("/admin/jogos/{$mainGame->id}/editar"))->assertNotFound();
        $this->get($this->hosted("/admin/times/{$theirs->home_team_id}"))->assertNotFound();
        $this->get($this->hosted("/admin/jogos/{$mine->id}/ao-vivo"))->assertOk();

        // Another channel's teams cannot go into this channel's games.
        $this->post($this->hosted('/admin/jogos'), [
            'home_team_id' => $mine->home_team_id, 'away_team_id' => $theirs->away_team_id,
            'competition' => 'Copa', 'kickoff_local' => '2026-12-20T16:00',
            'home_formation' => '4-3-3', 'away_formation' => '4-4-2',
        ])->assertSessionHasErrors('away_team_id');

        // New teams and people join the channel; the owner manages users but not channels.
        $this->post($this->hosted('/admin/times'), [
            'name' => 'Unidos', 'short_name' => 'UNI', 'primary_color' => '#112233', 'secondary_color' => '#ffffff',
            'crest_shape' => 'classic', 'crest_source' => 'none',
        ])->assertSessionHasNoErrors();
        $this->assertSame($a->id, Team::query()->where('name', 'Unidos')->value('channel_id'));

        $this->post($this->hosted('/admin/usuarios'), [
            'name' => 'Narrador', 'email' => 'narrador@example.com', 'password' => 'password',
            'password_confirmation' => 'password', 'permissions' => ['narrate'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($a->id, User::query()->where('email', 'narrador@example.com')->value('channel_id'));
        $this->get($this->hosted('/admin/usuarios'))->assertInertia(fn (Assert $page) => $page->has('users', 2));
        $this->get($this->hosted('/admin/canais'))->assertForbidden();

        // And the main site's panel never lists channel games.
        $this->actingAs(User::factory()->create(['is_master' => true]))->get($this->main('/admin/jogos'))
            ->assertInertia(fn (Assert $page) => $page->has('games', 1)->where('games.0.id', $mainGame->id));
    }

    public function test_each_channel_has_its_page_and_match_pages_live_on_their_own_domain(): void
    {
        $channel = Channel::factory()->create(['slug' => 'varzea', 'name' => 'Várzea FC']);
        $game = $this->game($channel, ['status' => GameStatus::FirstHalf]);
        $mainGame = $this->game(null, ['status' => GameStatus::FirstHalf]);
        $url = $game->publicUrl();

        $this->assertSame($this->hosted("/varzea/{$game->id}/{$game->slug()}"), $url);

        $this->get($this->hosted('/varzea'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Home')
                ->where('channel.name', 'Várzea FC')
                ->has('live', 1)
                ->where('live.0.id', $game->id)
                ->where('live.0.url', "/varzea/{$game->id}/{$game->slug()}"));
        $this->get($this->main('/'))->assertInertia(fn (Assert $page) => $page->has('live', 1)->where('live.0.id', $mainGame->id));

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('channel.slug', 'varzea'));
        $this->get($this->main("/{$game->id}/{$game->slug()}"))->assertMovedPermanently()->assertRedirect($url);
        Channel::factory()->create(['slug' => 'outro-canal']);
        $this->get($this->hosted("/outro-canal/{$game->id}"))->assertMovedPermanently()->assertRedirect($url);
        $this->get($this->hosted("/{$mainGame->id}/{$mainGame->slug()}"))
            ->assertMovedPermanently()
            ->assertRedirect(rtrim((string) config('app.url'), '/')."/{$mainGame->id}/{$mainGame->slug()}");

        $this->get($this->hosted('/nao-existe'))->assertNotFound();
        $this->get($this->hosted('/'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('hosted/Landing')->has('live', 1));
    }

    public function test_the_master_suspends_a_channel_and_it_goes_offline(): void
    {
        $channel = Channel::factory()->create(['slug' => 'varzea']);
        $member = $this->member($channel);
        $game = $this->game($channel);

        $this->actingAs(User::factory()->create(['is_master' => true]))
            ->get($this->main('/admin/canais'))
            ->assertInertia(fn (Assert $page) => $page->component('admin/channels/Index')->has('channels', 1));
        $this->put($this->main("/admin/canais/{$channel->id}/suspender"))->assertRedirect();
        auth()->logout();

        $this->get($this->hosted('/varzea'))->assertNotFound();
        $this->get($game->publicUrl())->assertNotFound();
        $this->post($this->hosted('/login'), ['email' => $member->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Este canal está suspenso. Fale com o Lance ao Vivo.']);

        $this->actingAs($member)->get($this->hosted('/admin/jogos'))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_site_master_can_change_or_remove_anything_in_any_channel(): void
    {
        $channel = Channel::factory()->create();
        $owner = $this->member($channel, ['is_master' => true]);
        $narrator = $this->member($channel, ['permissions' => ['narrate']]);
        $game = $this->game($channel);
        $spare = Team::factory()->create(['channel_id' => $channel->id, 'name' => 'Sem Jogos']);
        $master = User::factory()->create(['is_master' => true]);

        $this->actingAs($master)->get($this->main("/admin/canais/{$channel->id}"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/channels/Show')
                ->has('users', 2)->has('teams', 3)->has('games', 1)
                ->where('games.0.public_url', $game->publicUrl()));

        // Their screens open for the site master: narrate, edit a team, edit the channel's owner.
        $this->get($this->main("/admin/jogos/{$game->id}/ao-vivo"))->assertOk();
        $this->get($this->main("/admin/times/{$spare->id}"))->assertOk();
        $this->get($this->main("/admin/usuarios/{$owner->id}/editar"))->assertOk();

        $this->delete($this->main("/admin/usuarios/{$narrator->id}"))->assertRedirect();
        $this->delete($this->main("/admin/times/{$spare->id}"))->assertRedirect();
        $this->delete($this->main("/admin/jogos/{$game->id}"))->assertRedirect();
        $this->assertModelMissing($narrator);
        $this->assertModelMissing($spare);
        $this->assertModelMissing($game);

        // The person who created the channel leaves only with the channel.
        $this->delete($this->main("/admin/usuarios/{$owner->id}"))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertModelExists($owner);

        // Other main-site accounts keep to the main site, whatever their permissions.
        $this->actingAs(User::factory()->create())->get($this->main("/admin/times/{$game->home_team_id}"))->assertNotFound();
    }

    public function test_a_channel_cannot_go_past_its_limits(): void
    {
        config(['lanceaovivo.channel_limits.teams' => 1]);
        $owner = $this->member(Channel::factory()->create(), ['is_master' => true]);
        $team = fn (string $name) => [
            'name' => $name, 'short_name' => 'XYZ', 'primary_color' => '#112233', 'secondary_color' => '#ffffff',
            'crest_shape' => 'classic', 'crest_source' => 'none',
        ];

        $this->actingAs($owner)->post($this->hosted('/admin/times'), $team('Um'));
        $this->post($this->hosted('/admin/times'), $team('Dois'))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertSame(1, Team::query()->where('channel_id', $owner->channel_id)->count());

        // The main site has no limits.
        $this->actingAs(User::factory()->create(['is_master' => true]));
        $this->post($this->main('/admin/times'), $team('Três'));
        $this->post($this->main('/admin/times'), $team('Quatro'));
        $this->assertSame(2, Team::query()->whereNull('channel_id')->count());
    }

    public function test_imported_teams_belong_to_the_channel_that_imported_them(): void
    {
        $channel = Channel::factory()->create();
        $data = new TeamData('espn-1', 'Grêmio', 'GRE');
        $resolver = app(TeamResolver::class);

        $main = $resolver->inChannel(null)->team($data);
        $own = $resolver->inChannel($channel->id)->team($data);

        $this->assertNotSame($main->id, $own->id);
        $this->assertNull($main->channel_id);
        $this->assertSame($channel->id, $own->channel_id);
        $this->assertSame($own->id, $resolver->inChannel($channel->id)->team($data)->id);
    }

    public function test_no_channel_address_can_shadow_a_page_of_the_site(): void
    {
        foreach (Route::getRoutes() as $route) {
            $first = explode('/', $route->uri())[0];
            if ($route->getDomain() || $first === '' || str_starts_with($first, '{')) {
                continue;
            }

            $this->assertTrue(Channel::isReserved($first), "'{$first}' (/{$route->uri()}) should be a reserved channel address.");
            $this->assertDoesNotMatchRegularExpression('#^'.Channel::routePattern().'$#', $first);
        }

        $this->assertMatchesRegularExpression('#^'.Channel::routePattern().'$#', 'login-da-varzea');
        $this->get($this->hosted('/login'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/Login')->where('canRegister', true));
        $this->get($this->main('/login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
    }

    private function main(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    private function hosted(string $path): string
    {
        $base = (string) config('app.url');

        return str_replace((string) parse_url($base, PHP_URL_HOST), Hosted::domain(), rtrim($base, '/')).$path;
    }

    /** @param  array<string, mixed>  $attributes */
    private function member(Channel $channel, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['channel_id' => $channel->id])->save();

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    private function game(?Channel $channel, array $attributes = []): Game
    {
        $team = fn () => Team::factory()->state(['channel_id' => $channel?->id]);

        return Game::factory()
            ->for($team(), 'homeTeam')
            ->for($team(), 'awayTeam')
            ->state(['channel_id' => $channel?->id, ...$attributes])
            ->create();
    }
}
