<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Events\GameInteractionsUpdated;
use App\Jobs\SendGoalNotification;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FanInteractionsTest extends TestCase
{
    use RefreshDatabase;

    private const ALICE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const BRUNO = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([GameInteractionsUpdated::class]);
        config(['push.public_key' => null, 'push.private_key' => null]);
    }

    private function as(string $visitor): static
    {
        return $this->withCredentials()->withCookie(Visitor::COOKIE, $visitor);
    }

    public function test_the_public_page_carries_polls_and_reactions(): void
    {
        $game = Game::factory()->live()->create();

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertCookie(Visitor::COOKIE)
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.interactions_enabled', true)
                ->where('interactions.winner.total', 0)
                ->where('mine.winner', null)
                ->has('reactionEmojis', 5)
                ->where('pushKey', null));
    }

    public function test_fans_vote_on_the_winner_once_each_and_can_change_their_mind(): void
    {
        $game = Game::factory()->live()->create();

        $this->as(self::ALICE)->postJson(route('games.vote.winner', $game), ['choice' => 'home'])
            ->assertOk()
            ->assertJsonPath('interactions.winner.home', 1)
            ->assertJsonPath('mine.winner', 'home');
        $this->as(self::BRUNO)->postJson(route('games.vote.winner', $game), ['choice' => 'away'])->assertOk();
        $this->as(self::ALICE)->postJson(route('games.vote.winner', $game), ['choice' => 'draw'])
            ->assertJsonPath('interactions.winner', ['home' => 0, 'draw' => 1, 'away' => 1, 'total' => 2])
            ->assertJsonPath('mine.winner', 'draw');

        Event::assertDispatched(GameInteractionsUpdated::class, 3);
        $this->as(self::ALICE)->get(route('games.show', $game))
            ->assertInertia(fn (Assert $page) => $page->where('mine.winner', 'draw')->where('interactions.winner.total', 2));
    }

    public function test_the_winner_poll_closes_at_the_final_whistle(): void
    {
        $game = Game::factory()->finished()->create();

        $this->as(self::ALICE)->postJson(route('games.vote.winner', $game), ['choice' => 'home'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('choice');
        $this->postJson(route('games.vote.winner', $game), ['choice' => 'banana'])->assertUnprocessable();
    }

    public function test_the_man_of_the_match_vote_opens_in_the_second_half_for_players_on_the_pitch(): void
    {
        $game = Game::factory()->live()->create();
        $starter = Player::factory()->for($game->homeTeam)->create();
        $outsider = Player::factory()->for($game->homeTeam)->create();
        $game->lineups()->create(['team_id' => $game->home_team_id, 'player_id' => $starter->id, 'is_starter' => true, 'sort' => 0]);

        $this->as(self::ALICE)->postJson(route('games.vote.mvp', $game), ['player_id' => $starter->id])
            ->assertJsonValidationErrors(['player_id' => 'segundo tempo']);

        $game->update(['status' => GameStatus::SecondHalf, 'period_started_at' => now()]);

        $this->as(self::ALICE)->postJson(route('games.vote.mvp', $game), ['player_id' => $outsider->id])
            ->assertJsonValidationErrors('player_id');
        $this->as(self::ALICE)->postJson(route('games.vote.mvp', $game), ['player_id' => $starter->id])
            ->assertOk()
            ->assertJsonPath('mine.mvp', $starter->id)
            ->assertJsonPath('interactions.mvp.total', 1)
            ->assertJsonPath('interactions.mvp.top.0.name', $starter->name)
            ->assertJsonPath('interactions.mvp.top.0.votes', 1);
    }

    public function test_reactions_toggle_and_belong_to_the_match(): void
    {
        $game = Game::factory()->live()->create();
        $event = $game->events()->create(['type' => EventType::Chance, 'minute' => 10, 'period' => GameStatus::FirstHalf]);
        $elsewhere = GameEvent::query()->create([
            'game_id' => Game::factory()->create()->id, 'type' => EventType::Chance, 'minute' => 3,
        ]);

        $this->as(self::ALICE)->postJson(route('games.react', [$game, $event]), ['emoji' => 'fire'])
            ->assertOk()
            ->assertJsonPath("interactions.reactions.{$event->id}.fire", 1)
            ->assertJsonPath('mine.reactions', ["{$event->id}:fire"]);
        $this->as(self::BRUNO)->postJson(route('games.react', [$game, $event]), ['emoji' => 'fire'])
            ->assertJsonPath("interactions.reactions.{$event->id}.fire", 2);
        $this->as(self::ALICE)->postJson(route('games.react', [$game, $event]), ['emoji' => 'fire'])
            ->assertJsonPath("interactions.reactions.{$event->id}.fire", 1)
            ->assertJsonPath('mine.reactions', []);

        $this->postJson(route('games.react', [$game, $event]), ['emoji' => 'poop'])->assertUnprocessable();
        $this->postJson(route('games.react', [$game, $elsewhere]), ['emoji' => 'fire'])->assertNotFound();
    }

    public function test_the_narrator_can_switch_polls_and_reactions_off(): void
    {
        $game = Game::factory()->live()->create();
        $event = $game->events()->create(['type' => EventType::Chance, 'minute' => 10]);
        $this->as(self::ALICE)->postJson(route('games.vote.winner', $game), ['choice' => 'home'])->assertOk();

        $this->actingAs(User::factory()->withPermissions(['narrate'])->create())
            ->put(route('admin.games.interactions', $game), ['interactions_enabled' => false])
            ->assertRedirect();

        $this->assertFalse($game->fresh()->interactions_enabled);
        $this->postJson(route('games.vote.winner', $game), ['choice' => 'away'])->assertUnprocessable();
        $this->postJson(route('games.react', [$game, $event]), ['emoji' => 'fire'])->assertForbidden();
        // Votes already cast are kept.
        $this->get(route('admin.games.live', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('interactions.winner.home', 1)
                ->where('goalAlerts', ['enabled' => false, 'followers' => 0]));

        $this->actingAs(User::factory()->withPermissions(['view_games'])->create())
            ->put(route('admin.games.interactions', $game), ['interactions_enabled' => true])
            ->assertForbidden();
    }

    public function test_browsers_follow_and_unfollow_goal_alerts_for_a_match(): void
    {
        config(['push.public_key' => 'BPublicKey', 'push.private_key' => 'private']);
        $game = Game::factory()->live()->create();
        $other = Game::factory()->create();
        $subscription = [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
            'keys' => ['p256dh' => 'BKey', 'auth' => 'secret'],
            'content_encoding' => 'aes128gcm',
        ];

        $this->postJson(route('games.push.store', $game), $subscription)->assertNoContent();
        $this->postJson(route('games.push.store', $game), $subscription)->assertNoContent();
        $this->postJson(route('games.push.store', $other), $subscription)->assertNoContent();

        $this->assertSame(1, PushSubscription::query()->count());
        $this->assertSame(1, $game->pushSubscriptions()->count());
        $this->get(route('games.show', $game))->assertInertia(fn (Assert $page) => $page->where('pushKey', 'BPublicKey'));

        $this->deleteJson(route('games.push.destroy', $game), ['endpoint' => $subscription['endpoint']])->assertNoContent();
        $this->assertSame(0, $game->pushSubscriptions()->count());
        $this->assertSame(1, PushSubscription::query()->count(), 'still follows the other match');

        $this->deleteJson(route('games.push.destroy', $other), ['endpoint' => $subscription['endpoint']])->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());

        $this->postJson(route('games.push.store', $game), [...$subscription, 'endpoint' => 'http://insecure.test/x'])
            ->assertJsonValidationErrors('endpoint');
    }

    public function test_a_goal_from_the_narrator_alerts_followers_only_while_the_match_is_on(): void
    {
        Queue::fake();
        $narrator = User::factory()->withPermissions(['narrate'])->create();
        $live = Game::factory()->live()->create();
        $scheduled = Game::factory()->create();

        $this->actingAs($narrator)->post(route('admin.games.events.store', $live), [
            'type' => 'goal', 'team_id' => $live->home_team_id,
        ])->assertRedirect();
        $this->actingAs($narrator)->post(route('admin.games.events.store', $live), [
            'type' => 'chance', 'team_id' => $live->home_team_id,
        ])->assertRedirect();
        $this->actingAs($narrator)->post(route('admin.games.events.store', $scheduled), [
            'type' => 'goal', 'team_id' => $scheduled->home_team_id, 'minute' => 5,
        ])->assertRedirect();

        Queue::assertPushed(SendGoalNotification::class, 1);
        Queue::assertPushed(fn (SendGoalNotification $job) => $job->eventId === $live->events()->where('type', 'goal')->value('id'));
    }

    public function test_the_goal_alert_reads_like_a_scoreboard(): void
    {
        $game = Game::factory()->live()->create(['home_score' => 2, 'away_score' => 1]);
        $scorer = Player::factory()->for($game->awayTeam)->create(['name' => 'Zé Gol']);
        $event = $game->events()->create([
            'type' => EventType::OwnGoal, 'team_id' => $game->away_team_id, 'player_id' => $scorer->id,
            'minute' => 45, 'extra_minute' => 2,
        ]);

        $payload = SendGoalNotification::payload($event->fresh(), $game->homeTeam->name, null);

        $this->assertSame("⚽ GOL do {$game->homeTeam->name}!", $payload['title']);
        $this->assertSame(
            "{$game->homeTeam->short_name} 2 x 1 {$game->awayTeam->short_name} · 45+2' · Zé Gol (contra)",
            $payload['body'],
        );
        $this->assertSame(route('games.show', $game, absolute: false), $payload['url']);
        $this->assertSame('/icon-192.png', $payload['icon']);
    }
}
