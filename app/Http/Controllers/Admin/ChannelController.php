<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Game;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The main site's master oversees the channels people signed up. */
class ChannelController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/channels/Index', [
            'channels' => Channel::query()
                ->with('owner')
                ->withCount(['games', 'teams', 'users'])
                ->latest()
                ->get()
                ->map(fn (Channel $channel) => [
                    ...$channel->toSummary(),
                    'owner' => $channel->owner ? [
                        'name' => $channel->owner->name,
                        'email' => $channel->owner->email,
                        'verified' => $channel->owner->email_verified_at !== null,
                    ] : null,
                    'games_count' => $channel->games_count,
                    'teams_count' => $channel->teams_count,
                    'users_count' => $channel->users_count,
                    'suspended' => $channel->isSuspended(),
                    'created_at' => $channel->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /** Everything in one channel, for the site master to change or remove. */
    public function show(Channel $channel): Response
    {
        return Inertia::render('admin/channels/Show', [
            'channel' => [
                ...$channel->toSummary(),
                'suspended' => $channel->isSuspended(),
                'created_at' => $channel->created_at?->toIso8601String(),
            ],
            'users' => $channel->users()->orderByDesc('is_master')->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_master' => $user->is_master,
                    'verified' => $user->email_verified_at !== null,
                    'permissions' => $user->is_master ? array_keys(User::PERMISSIONS) : ($user->permissions ?? []),
                ]),
            'teams' => $channel->teams()->withCount('players')->orderBy('name')->get()
                ->map(fn (Team $team) => [...$team->toSummary(), 'players_count' => $team->players_count]),
            'games' => $channel->games()->with('homeTeam', 'awayTeam', 'channel')->orderByDesc('kickoff_at')->get()
                ->map(fn (Game $game) => [...$game->toSummary(), 'public_url' => $game->publicUrl()]),
            'permissions' => User::permissionOptions(),
        ]);
    }

    public function suspend(Channel $channel): RedirectResponse
    {
        $channel->forceFill(['suspended_at' => now()])->save();
        $channel->games()->with('feed')->get()->each(fn ($game) => $game->feed?->update(['enabled' => false]));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$channel->name} foi suspenso: a página saiu do ar e a equipe não entra mais no painel."]);

        return back();
    }

    public function restore(Channel $channel): RedirectResponse
    {
        $channel->forceFill(['suspended_at' => null])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$channel->name} voltou ao ar."]);

        return back();
    }

    public function destroy(Channel $channel): RedirectResponse
    {
        $name = $channel->name;
        $channel->teams()->get()->each->deleteUploadedCrest();
        $channel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$name} e tudo o que era dele foram excluídos."]);

        return to_route('admin.channels.index');
    }
}
