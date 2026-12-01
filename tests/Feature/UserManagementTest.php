<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_master_lists_users_with_the_permission_options(): void
    {
        $master = User::factory()->master()->create();
        User::factory()->withPermissions(['narrate'])->create();

        $this->actingAs($master)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/Index')
                ->has('users', 2)
                ->where('users.0.is_master', true)
                ->has('permissions', count(User::PERMISSIONS)));
    }

    public function test_a_user_is_created_with_the_chosen_permissions(): void
    {
        $master = User::factory()->master()->create();

        $this->actingAs($master)
            ->post(route('admin.users.store'), [
                'name' => 'Narrador',
                'email' => 'narrador@example.com',
                'password' => 'secret-password',
                'password_confirmation' => 'secret-password',
                'permissions' => ['narrate'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'narrador@example.com')->firstOrFail();

        $this->assertFalse($user->is_master);
        $this->assertSame(['narrate'], $user->permissions);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->can('narrate'));
        $this->assertFalse($user->can('manage_teams'));
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        $master = User::factory()->master()->create();

        $this->actingAs($master)
            ->post(route('admin.users.store'), [
                'name' => 'Alguém',
                'email' => 'alguem@example.com',
                'password' => 'secret-password',
                'password_confirmation' => 'secret-password',
                'permissions' => ['root'],
            ])
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_permissions_can_be_changed_and_the_password_kept(): void
    {
        $master = User::factory()->master()->create();
        $user = User::factory()->withPermissions(['narrate'])->create();
        $hash = $user->password;

        $this->actingAs($master)
            ->put(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'password' => '',
                'password_confirmation' => '',
                'permissions' => ['manage_teams', 'manage_games'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertSame(['manage_teams', 'manage_games'], $user->permissions);
        $this->assertSame($hash, $user->password);
    }

    public function test_the_master_cannot_be_deleted(): void
    {
        $master = User::factory()->master()->create();
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $master))
            ->assertRedirect();

        $this->assertModelExists($master);
    }

    public function test_the_master_cannot_delete_its_own_account_from_settings(): void
    {
        $master = User::factory()->master()->create();

        $this->actingAs($master)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect();

        $this->assertModelExists($master);
        $this->assertAuthenticatedAs($master);
    }

    public function test_users_cannot_delete_themselves_from_the_users_list(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertRedirect();

        $this->assertModelExists($admin);
    }

    public function test_a_regular_user_can_be_deleted(): void
    {
        $master = User::factory()->master()->create();
        $user = User::factory()->create();

        $this->actingAs($master)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'));

        $this->assertModelMissing($user);
    }

    public function test_only_the_master_edits_the_master_account(): void
    {
        $master = User::factory()->master()->create();
        $admin = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.users.edit', $master))->assertForbidden();
        $this->actingAs($admin)
            ->put(route('admin.users.update', $master), [
                'name' => 'Outro nome',
                'email' => $master->email,
                'permissions' => [],
            ])
            ->assertForbidden();

        $this->actingAs($master)->get(route('admin.users.edit', $master))->assertOk();
    }

    public function test_the_master_keeps_every_permission_when_edited(): void
    {
        $master = User::factory()->master()->create();

        $this->actingAs($master)
            ->put(route('admin.users.update', $master), [
                'name' => 'Dono',
                'email' => $master->email,
                'permissions' => [],
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame(array_keys(User::PERMISSIONS), $master->refresh()->permissions);
    }

    public function test_a_user_cannot_remove_their_own_user_management(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'permissions' => ['narrate'],
            ])
            ->assertSessionHasErrors('permissions');

        $this->assertContains('manage_users', $admin->refresh()->permissions ?? []);
    }

    public function test_a_narrator_only_reaches_the_games_list_and_the_live_screen(): void
    {
        $narrator = User::factory()->withPermissions(['narrate'])->create();
        $game = Game::factory()->create();

        $this->actingAs($narrator);

        $this->get(route('dashboard'))->assertRedirect(route('admin.games.index'));
        $this->get(route('admin.games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.can.narrate', true)
                ->where('auth.can.manage_games', false)
                ->where('auth.can.manage_teams', false)
                ->where('auth.can.manage_users', false));
        $this->get(route('admin.games.live', $game))->assertOk();

        $this->get(route('admin.games.create'))->assertForbidden();
        $this->get(route('admin.games.edit', $game))->assertForbidden();
        $this->delete(route('admin.games.destroy', $game))->assertForbidden();
        $this->get(route('admin.teams.index'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_a_team_editor_cannot_narrate(): void
    {
        $editor = User::factory()->withPermissions(['manage_teams'])->create();
        $game = Game::factory()->create();

        $this->actingAs($editor);

        $this->get(route('dashboard'))->assertRedirect(route('admin.teams.index'));
        $this->get(route('admin.teams.index'))->assertOk();
        $this->get(route('admin.games.index'))->assertForbidden();
        $this->get(route('admin.games.live', $game))->assertForbidden();
    }

    public function test_a_user_without_permissions_lands_on_the_profile(): void
    {
        $user = User::factory()->withPermissions([])->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.edit'));
    }
}
