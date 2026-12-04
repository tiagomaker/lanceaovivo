<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Events\GameInteractionsUpdated;
use App\Events\GameSummaryUpdated;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([GameUpdated::class, GameSummaryUpdated::class, GameInteractionsUpdated::class]);
        config(['push.public_key' => null, 'push.private_key' => null]);

        // Production keeps the cache in files, which only hold plain arrays.
        config(['cache.stores.file.path' => storage_path('framework/testing/cache')]);
        Cache::setDefaultDriver('file');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    public function test_the_match_page_is_shared_until_the_narrator_changes_it(): void
    {
        $game = Game::factory()->live()->create(['referee' => 'Anderson Daronco']);

        $this->get($game->publicUrl())->assertInertia(fn (Assert $page) => $page->where('game.referee', 'Anderson Daronco'));

        // A change that skips the narrator's screens waits for the copy to expire...
        Game::query()->whereKey($game->id)->update(['referee' => 'Raphael Claus']);
        $this->get($game->publicUrl())->assertInertia(fn (Assert $page) => $page->where('game.referee', 'Anderson Daronco'));

        // ...while anything the narrator saves shows on the next reload.
        $narrator = User::factory()->create(['permissions' => ['narrate']]);
        $this->actingAs($narrator)->post(route('admin.games.events.store', $game), [
            'type' => EventType::Chance->value, 'minute' => 12, 'text' => 'Chute de fora da área',
        ])->assertRedirect();
        auth()->logout();

        $this->get($game->publicUrl())->assertInertia(fn (Assert $page) => $page
            ->where('game.referee', 'Raphael Claus')
            ->where('game.events.0.text', 'Chute de fora da área'));
    }

    public function test_votes_count_for_everyone_right_away_and_reactions_stay_an_object(): void
    {
        $game = Game::factory()->live()->create();
        $event = $game->events()->create(['type' => EventType::Chance, 'minute' => 10, 'period' => GameStatus::FirstHalf]);

        $this->get($game->publicUrl())->assertInertia(fn (Assert $page) => $page
            ->where('interactions.winner.total', 0)
            ->where('interactions.reactions', []));
        $this->assertStringContainsString('"reactions":{}', $this->get($game->publicUrl())->getContent() ?: '');

        $this->withCookie(Visitor::COOKIE, str_repeat('a', 32))
            ->postJson(route('games.vote.winner', $game), ['choice' => 'home'])->assertOk();
        $this->withCookie(Visitor::COOKIE, str_repeat('b', 32))
            ->postJson(route('games.react', [$game, $event]), ['emoji' => 'fire'])->assertOk();

        $this->withCookie(Visitor::COOKIE, str_repeat('c', 32))->get($game->publicUrl())
            ->assertInertia(fn (Assert $page) => $page
                ->where('interactions.winner.home', 1)
                ->where("interactions.reactions.{$event->id}.fire", 1));
    }

    public function test_shared_copies_tell_the_current_time(): void
    {
        $game = Game::factory()->live()->create();

        $this->get($game->publicUrl())->assertOk();
        $this->get(route('home'))->assertOk();

        // The page's clock counts from server_time: an old one makes it run late.
        $this->travel(12)->seconds();
        $now = now()->toIso8601String();

        $this->get($game->publicUrl())->assertInertia(fn (Assert $page) => $page->where('game.server_time', $now));
        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('live.0.server_time', $now));
    }

    public function test_games_lists_follow_the_score(): void
    {
        $game = Game::factory()->live()->create(['home_score' => 0]);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('live.0.home_score', 0));

        $game->events()->create(['type' => EventType::Goal, 'minute' => 30, 'period' => GameStatus::FirstHalf, 'team_id' => $game->home_team_id]);
        $game->recalculateScore();
        $game->broadcastChange();

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('live.0.home_score', 1));

        // A deleted game leaves the lists at once.
        $this->actingAs(User::factory()->create(['is_master' => true]))->delete(route('admin.games.destroy', $game));
        auth()->logout();
        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->has('live', 0));
    }
}
