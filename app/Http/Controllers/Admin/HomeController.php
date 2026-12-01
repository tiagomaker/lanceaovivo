<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sends each user to the first admin area they are allowed to open.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        $route = match (true) {
            $user?->can('view_games') ?? false => 'admin.games.index',
            $user?->can('manage_teams') ?? false => 'admin.teams.index',
            $user?->can('manage_users') ?? false => 'admin.users.index',
            default => 'profile.edit',
        };

        return to_route($route);
    }
}
