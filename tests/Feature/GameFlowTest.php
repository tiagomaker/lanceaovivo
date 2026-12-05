<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\Position;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GameFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function squad(Team $team, int $count = 16): void
    {
        Player::factory()
            ->count($count)
            ->for($team)
            ->state(new Sequence(fn (Sequence $s) => [
                'number' => $s->index + 1,
                'position' => match (true) {
                    $s->index === 0 || $s->index === 11 => Position::Goalkeeper,
                    $s->index <= 4 || $s->index === 12 => Position::Defender,
                    $s->index <= 7 || $s->index === 13 => Position::Midfielder,
                    default => Position::Forward,
                },
            ]))
            ->create();
    }

    public function test_guests_cannot_reach_the_control_room(): void
    {
        $game = Game::factory()->create();

        $this->get(route('admin.games.live', $game))->assertRedirect(route('login'));
        $this->post(route('admin.games.events.store', $game), ['type' => 'comment', 'text' => 'oi'])
            ->assertRedirect(route('login'));
    }

    public function test_public_pages_render_with_live_data(): void
    {
        $live = Game::factory()->live()->create();
        Game::factory()->create();
        Game::factory()->finished()->create();

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->has('live', 1)
                ->has('upcoming', 1)
                ->has('finished', 1));

        $this->get($live->publicUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('games/Show')
                ->where('game.id', $live->id)
                ->where('game.is_live', true)
                ->has('game.events')
                ->has('game.lineups.home.starters'));
    }

    public function test_goals_update_the_score_and_own_goals_count_for_the_opponent(): void
    {
        $game = Game::factory()->live()->create();
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.events.store', $game), ['type' => 'goal', 'team_id' => $game->home_team_id])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.games.events.store', $game), ['type' => 'own_goal', 'team_id' => $game->home_team_id])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.games.events.store', $game), ['type' => 'penalty_goal', 'team_id' => $game->away_team_id])
            ->assertSessionHasNoErrors();

        $game->refresh();
        $this->assertSame(1, $game->home_score);
        $this->assertSame(2, $game->away_score);

        $game->events()->where('type', EventType::OwnGoal)->first()->delete();
        $game->recalculateScore();
        $this->assertSame(1, $game->fresh()->away_score);
    }

    public function test_quick_events_get_the_running_minute_and_written_narration(): void
    {
        $game = Game::factory()->live()->create();
        $this->squad($game->homeTeam);
        $scorer = $game->homeTeam->players()->where('number', 9)->first();
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.events.store', $game), [
            'type' => 'goal',
            'team_id' => $game->home_team_id,
            'player_id' => $scorer->id,
        ])->assertSessionHasNoErrors();

        $event = $game->events()->first();
        $this->assertSame(21, $event->minute);
        $this->assertSame(GameStatus::FirstHalf, $event->period);
        $this->assertStringContainsString($scorer->name, $event->text);
        $this->assertStringContainsString($game->homeTeam->name, $event->text);
    }

    public function test_a_typed_minute_puts_the_lance_in_the_half_it_happened(): void
    {
        $game = Game::factory()->live()->create();
        $this->actingAs(User::factory()->create());
        $goal = fn (int $minute) => $this
            ->post(route('admin.games.events.store', $game), ['type' => 'goal', 'team_id' => $game->home_team_id, 'minute' => $minute])
            ->assertSessionHasNoErrors();

        // A goal the narrator only logs at the interval is still a first-half goal, not an "Int" lance.
        $this->put(route('admin.games.status', $game), ['status' => 'half_time']);
        $goal(30);
        $this->assertSame(GameStatus::FirstHalf, $game->events()->where('minute', 30)->sole()->period);

        // Without a minute, a lance at the interval keeps belonging to the interval.
        $this->post(route('admin.games.events.store', $game), ['type' => 'comment', 'text' => 'Times no vestiário.']);
        $interval = $game->events()->where('type', EventType::Comment)->sole();
        $this->assertSame(GameStatus::HalfTime, $interval->period);

        // Typing its minute afterwards moves it into the half.
        $this->put(route('admin.games.events.update', [$game, $interval]), ['type' => 'comment', 'text' => 'Times no vestiário.', 'minute' => 44])
            ->assertSessionHasNoErrors();
        $this->assertSame(GameStatus::FirstHalf, $interval->refresh()->period);

        $this->put(route('admin.games.status', $game), ['status' => 'second_half']);
        $goal(60);
        $this->travel(47)->minutes();
        $this->put(route('admin.games.status', $game), ['status' => 'finished']);

        // Forgotten goals typed after the final whistle go to their own minute, below the whistle.
        $goal(67);
        $goal(12);
        $this->assertSame(GameStatus::SecondHalf, $game->events()->where('minute', 67)->sole()->period);
        $this->assertSame(GameStatus::FirstHalf, $game->events()->where('minute', 12)->sole()->period);

        $goals = collect($game->fresh()->toPayload()['events'])->where('type', 'goal')->pluck('minute')->all();
        $this->assertSame([67, 60, 30, 12], $goals);
        $this->assertStringStartsWith('Fim de jogo!', $game->fresh()->toPayload()['events'][0]['text']);
    }

    public function test_stoppage_time_typed_afterwards_moves_the_lance_too(): void
    {
        $game = Game::factory()->live()->create();
        $this->actingAs(User::factory()->create());
        $lance = ['type' => 'goal', 'team_id' => $game->home_team_id];

        // A goal tapped at the interval, with no minute, is an interval lance at 45'.
        $this->put(route('admin.games.status', $game), ['status' => 'half_time']);
        $this->post(route('admin.games.events.store', $game), $lance)->assertSessionHasNoErrors();
        $goal = $game->events()->where('type', EventType::Goal)->sole();
        $this->assertSame([45, GameStatus::HalfTime], [$goal->minute, $goal->period]);

        // Saving it again as it is leaves it there.
        $this->put(route('admin.games.events.update', [$game, $goal]), [...$lance, 'minute' => 45])->assertSessionHasNoErrors();
        $this->assertSame(GameStatus::HalfTime, $goal->refresh()->period);

        // Typing only the stoppage minute, 45+2, files it under the first half.
        $this->put(route('admin.games.events.update', [$game, $goal]), [...$lance, 'minute' => 45, 'extra_minute' => 2])->assertSessionHasNoErrors();
        $this->assertSame([2, GameStatus::FirstHalf], [$goal->refresh()->extra_minute, $goal->period]);
    }

    public function test_a_minute_corrected_with_the_match_back_at_pre_game_keeps_the_lances_half(): void
    {
        $game = Game::factory()->live()->create();
        $this->actingAs(User::factory()->create());
        $lance = ['type' => 'goal', 'team_id' => $game->home_team_id];
        $this->post(route('admin.games.events.store', $game), [...$lance, 'minute' => 10])->assertSessionHasNoErrors();
        $goal = $game->events()->where('type', EventType::Goal)->sole();

        // "Corrigir período" can set a match back to pre-game; a lance edited then is not a "Pré" lance.
        $game->update(['status' => GameStatus::Scheduled]);
        $this->put(route('admin.games.events.update', [$game, $goal]), [...$lance, 'minute' => 12])->assertSessionHasNoErrors();
        $this->assertSame([12, GameStatus::FirstHalf], [$goal->refresh()->minute, $goal->period]);
    }

    public function test_a_scheduler_without_the_narrate_permission_goes_back_to_the_list(): void
    {
        $home = Team::factory()->create();
        $away = Team::factory()->create();
        $this->squad($home);
        $this->squad($away);
        $form = [
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'competition' => 'Copa Serra Gaúcha',
            'kickoff_local' => '2026-12-06T16:00',
            'home_formation' => '4-3-3',
            'away_formation' => '4-4-2',
        ];

        // The live screen is the narrator's: sending a scheduler there ends on a 403 page.
        $this->actingAs(User::factory()->withPermissions(['manage_games'])->create());
        $this->post(route('admin.games.store'), $form)->assertRedirect(route('admin.games.index'));
        $game = Game::query()->sole();
        $this->put(route('admin.games.update', $game), [...$form, 'round' => 'Final'])->assertRedirect(route('admin.games.index'));
        $this->assertSame('Final', $game->refresh()->round);

        $this->actingAs(User::factory()->withPermissions(['manage_games', 'narrate'])->create());
        $this->put(route('admin.games.update', $game), $form)->assertRedirect(route('admin.games.live', $game));
    }

    public function test_event_validation_rejects_incomplete_or_foreign_data(): void
    {
        $game = Game::factory()->live()->create();
        $this->squad($game->awayTeam);
        $awayPlayer = $game->awayTeam->players()->first();
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.events.store', $game), ['type' => 'goal'])
            ->assertSessionHasErrors('team_id');
        $this->post(route('admin.games.events.store', $game), ['type' => 'comment'])
            ->assertSessionHasErrors('text');
        $this->post(route('admin.games.events.store', $game), [
            'type' => 'yellow_card', 'team_id' => $game->home_team_id, 'player_id' => $awayPlayer->id,
        ])->assertSessionHasErrors('player_id');
        $this->post(route('admin.games.events.store', $game), ['type' => 'whistle'])
            ->assertSessionHasErrors('type');

        $this->assertSame(0, $game->events()->count());
    }

    public function test_moving_the_match_forward_blows_the_whistle(): void
    {
        $game = Game::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.games.status', $game), ['status' => 'first_half'])->assertSessionHasNoErrors();
        $game->refresh();
        $this->assertSame(GameStatus::FirstHalf, $game->status);
        $this->assertNotNull($game->period_started_at);
        $this->assertSame([1, null], $game->currentMinute());

        $this->put(route('admin.games.status', $game), ['status' => 'first_half', 'minute' => 30]);
        $this->assertSame([30, null], $game->fresh()->currentMinute());

        $this->put(route('admin.games.status', $game), ['status' => 'half_time']);
        $this->put(route('admin.games.status', $game), ['status' => 'second_half']);
        $this->put(route('admin.games.status', $game), ['status' => 'finished']);

        $whistles = $game->events()->where('type', EventType::Whistle)->orderBy('id')->pluck('text');
        $this->assertCount(4, $whistles);
        $this->assertStringStartsWith('Fim de jogo!', $whistles->last());

        // Going back (fixing a misclick) does not narrate anything new.
        $this->put(route('admin.games.status', $game), ['status' => 'second_half']);
        $this->assertSame(4, $game->events()->where('type', EventType::Whistle)->count());
    }

    public function test_stats_keep_possession_adding_up_to_100(): void
    {
        $game = Game::factory()->live()->create();
        $this->actingAs(User::factory()->create());

        $side = ['possession' => 62, 'shots' => 9, 'shots_on_target' => 4, 'corners' => 5, 'fouls' => 11, 'offsides' => 2];

        $this->put(route('admin.games.stats', $game), [
            'home' => $side,
            'away' => [...$side, 'possession' => 90],
        ])->assertSessionHasNoErrors();

        $stats = $game->fresh()->stats;
        $this->assertSame(62, $stats['home']['possession']);
        $this->assertSame(38, $stats['away']['possession']);
        $this->assertSame(9, $stats['away']['shots']);
    }

    public function test_stats_are_shown_by_default_and_can_be_hidden_from_the_public(): void
    {
        $game = Game::factory()->live()->create();

        $this->get($game->publicUrl())
            ->assertInertia(fn (Assert $page) => $page->where('game.show_stats', true));

        $this->put(route('admin.games.statsVisibility', $game), ['show_stats' => false])
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());

        $this->put(route('admin.games.statsVisibility', $game), ['show_stats' => 'talvez'])
            ->assertSessionHasErrors('show_stats');
        $this->put(route('admin.games.statsVisibility', $game), [])
            ->assertSessionHasErrors('show_stats');

        $this->put(route('admin.games.statsVisibility', $game), ['show_stats' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($game->fresh()->show_stats);

        $this->get($game->publicUrl())
            ->assertInertia(fn (Assert $page) => $page->where('game.show_stats', false));

        $this->put(route('admin.games.statsVisibility', $game), ['show_stats' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($game->fresh()->show_stats);
    }

    public function test_lineup_needs_eleven_starters_and_a_captain_among_them(): void
    {
        $game = Game::factory()->create();
        $this->squad($game->homeTeam);
        $ids = $game->homeTeam->players()->orderBy('number')->pluck('id')->all();
        $this->actingAs(User::factory()->create());

        $payload = [
            'side' => 'home',
            'formation' => '4-4-2',
            'starters' => array_slice($ids, 0, 11),
            'bench' => array_slice($ids, 11),
            'captain_id' => $ids[3],
        ];

        $this->put(route('admin.games.lineup', $game), [...$payload, 'starters' => array_slice($ids, 0, 10)])
            ->assertSessionHasErrors('starters');
        $this->put(route('admin.games.lineup', $game), [...$payload, 'captain_id' => $ids[12]])
            ->assertSessionHasErrors('captain_id');
        $this->put(route('admin.games.lineup', $game), [...$payload, 'bench' => [$ids[0]]])
            ->assertSessionHasErrors('bench');

        $this->put(route('admin.games.lineup', $game), $payload)->assertSessionHasNoErrors();

        $game->refresh();
        $this->assertSame('4-4-2', $game->home_formation);
        $lineup = $game->toPayload()['lineups']['home'];
        $this->assertCount(11, $lineup['starters']);
        $this->assertCount(5, $lineup['bench']);
        $this->assertSame(Position::Goalkeeper->value, $lineup['starters'][0]['position']);
        $this->assertTrue(collect($lineup['starters'])->firstWhere('id', $ids[3])['is_captain']);
    }

    public function test_creating_a_game_suggests_both_lineups(): void
    {
        [$home, $away] = Team::factory()->count(2)->create();
        $this->squad($home);
        $this->squad($away);
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.games.store'), [
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'competition' => 'Copa Serra Gaúcha',
            'kickoff_local' => now()->addDay()->format('Y-m-d\TH:i'),
            'home_formation' => '4-3-3',
            'away_formation' => '3-5-2',
        ])->assertSessionHasNoErrors();

        $game = Game::firstOrFail();
        $this->assertSame(11, $game->lineups()->where('team_id', $home->id)->where('is_starter', true)->count());
        $this->assertSame(11, $game->lineups()->where('team_id', $away->id)->where('is_starter', true)->count());
    }
}
