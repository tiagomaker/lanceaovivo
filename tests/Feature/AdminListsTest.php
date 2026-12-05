<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Channel;
use App\Models\Game;
use App\Models\Team;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminListsTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->master = User::factory()->create(['is_master' => true, 'name' => 'Master']);
    }

    public function test_games_are_split_into_upcoming_and_finished_a_page_at_a_time(): void
    {
        $gremio = Team::factory()->create(['name' => 'Grêmio', 'short_name' => 'GRE']);
        $live = $this->game($gremio, ['status' => GameStatus::SecondHalf, 'kickoff_at' => now()->subHour()]);
        $soon = $this->game(null, ['kickoff_at' => now()->addHour()]);
        $later = $this->game(null, ['kickoff_at' => now()->addDays(2)]);
        for ($i = 1; $i <= 22; $i++) {
            $this->game(null, ['status' => GameStatus::Finished, 'kickoff_at' => now()->subDays($i)]);
        }

        $this->actingAs($this->master)->get($this->url('/admin/jogos'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/games/Index')
                ->where('tab', 'upcoming')
                ->where('counts', ['upcoming' => 3, 'finished' => 22])
                // Live first, then the soonest kickoff.
                ->where('games.0.id', $live->id)
                ->where('games.1.id', $soon->id)
                ->where('games.2.id', $later->id)
                ->where('pagination.total', 3)
            );

        $this->actingAs($this->master)->get($this->url('/admin/jogos?situacao=encerrados'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'finished')
                ->has('games', 20)
                ->where('pagination', ['current' => 1, 'last' => 2, 'total' => 22, 'from' => 1, 'to' => 20, 'per_page' => 20])
            );

        // Past the end: the last page.
        $this->actingAs($this->master)->get($this->url('/admin/jogos?situacao=encerrados&pagina=9'))
            ->assertInertia(fn (Assert $page) => $page->has('games', 2)->where('pagination.current', 2));
    }

    public function test_the_game_search_ignores_accents_and_case(): void
    {
        $gremio = Team::factory()->create(['name' => 'Grêmio', 'short_name' => 'GRE']);
        $match = $this->game($gremio, ['competition' => 'Copa do Brasil']);
        $this->game(null, ['competition' => 'Gauchão']);

        foreach (['gremio', 'GRÊMIO', 'copa do br'] as $search) {
            $this->actingAs($this->master)->get($this->url('/admin/jogos?busca='.urlencode($search)))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('search', $search)
                    ->has('games', 1)
                    ->where('games.0.id', $match->id)
                    ->where('counts.upcoming', 1)
                );
        }

        $this->actingAs($this->master)->get($this->url('/admin/jogos?busca=gauchao'))
            ->assertInertia(fn (Assert $page) => $page->has('games', 1));
    }

    public function test_teams_are_searched_and_paged(): void
    {
        Team::factory()->create(['name' => 'São Paulo', 'short_name' => 'SAO', 'city' => 'São Paulo']);
        Team::factory()->create(['name' => 'Santos', 'short_name' => 'SAN', 'city' => 'Santos']);
        Team::factory()->count(30)->create();

        $this->actingAs($this->master)->get($this->url('/admin/times'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('teams', 30)
                ->where('pagination.total', 32)
                ->where('pagination.last', 2)
            );

        $this->actingAs($this->master)->get($this->url('/admin/times?busca=sao+paulo'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('teams', 1)
                ->where('teams.0.name', 'São Paulo')
            );
    }

    public function test_a_channel_sees_only_its_own_teams_in_a_search(): void
    {
        $channel = Channel::factory()->create();
        $member = User::factory()->create(['is_master' => true]);
        $member->forceFill(['channel_id' => $channel->id])->save();
        Team::factory()->create(['name' => 'Inter do Canal', 'channel_id' => $channel->id]);
        Team::factory()->create(['name' => 'Inter do Site']);

        $this->actingAs($member)->get($this->hosted('/admin/times?busca=inter'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('teams', 1)
                ->where('teams.0.name', 'Inter do Canal')
            );
    }

    public function test_users_are_searched_by_name_or_email(): void
    {
        User::factory()->create(['name' => 'Ana Narradora', 'email' => 'ana@exemplo.com']);
        User::factory()->create(['name' => 'Beto', 'email' => 'beto@outro.com']);

        $this->actingAs($this->master)->get($this->url('/admin/usuarios?busca=exemplo'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 1)
                ->where('users.0.name', 'Ana Narradora')
                ->where('pagination.total', 1)
            );
    }

    public function test_channels_are_searched_by_name_or_owner(): void
    {
        $varzea = Channel::factory()->create(['name' => 'Várzea do Bairro', 'slug' => 'varzea']);
        $owner = User::factory()->create(['is_master' => true, 'name' => 'Dona Rita', 'email' => 'rita@exemplo.com']);
        $owner->forceFill(['channel_id' => $varzea->id])->save();
        Channel::factory()->create(['name' => 'Outro Canal', 'slug' => 'outro']);

        foreach (['varzea', 'rita@'] as $search) {
            $this->actingAs($this->master)->get($this->url('/admin/canais?busca='.urlencode($search)))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('channels', 1)
                    ->where('channels.0.slug', 'varzea')
                );
        }
    }

    public function test_a_channels_games_are_paged_and_searched(): void
    {
        $channel = Channel::factory()->create();
        $team = fn () => Team::factory()->state(['channel_id' => $channel->id]);
        Game::factory()->count(21)->for($team(), 'homeTeam')->for($team(), 'awayTeam')->state(['channel_id' => $channel->id])->create();
        $final = Game::factory()->for($team(), 'homeTeam')->for($team(), 'awayTeam')
            ->state(['channel_id' => $channel->id, 'competition' => 'Final da Várzea'])->create();

        $this->actingAs($this->master)->get($this->url("/admin/canais/{$channel->id}"))
            ->assertInertia(fn (Assert $page) => $page
                ->has('games', 20)
                ->where('gamesPagination.total', 22)
            );

        $this->actingAs($this->master)->get($this->url("/admin/canais/{$channel->id}?busca=varzea"))
            ->assertInertia(fn (Assert $page) => $page
                ->has('games', 1)
                ->where('games.0.id', $final->id)
            );
    }

    /** @param  array<string, mixed>  $attributes */
    private function game(?Team $home, array $attributes = []): Game
    {
        return Game::factory()
            ->for($home ?? Team::factory(), 'homeTeam')
            ->state($attributes)
            ->create();
    }

    private function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    private function hosted(string $path): string
    {
        $base = (string) config('app.url');

        return str_replace((string) parse_url($base, PHP_URL_HOST), Hosted::domain(), rtrim($base, '/')).$path;
    }
}
