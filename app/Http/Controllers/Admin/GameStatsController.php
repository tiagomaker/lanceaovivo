<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GameStatsController extends Controller
{
    public function update(Request $request, Game $game): RedirectResponse
    {
        $rules = [];
        foreach (['home', 'away'] as $side) {
            foreach (Game::STAT_KEYS as $key) {
                $rules["{$side}.{$key}"] = $key === 'possession' && $side === 'away'
                    ? ['nullable']
                    : ['required', 'integer', 'min:0', $key === 'possession' ? 'max:100' : 'max:99'];
            }
        }

        $data = $request->validate($rules);
        $data['away']['possession'] = 100 - (int) $data['home']['possession'];

        $stats = [];
        foreach (['home', 'away'] as $side) {
            foreach (Game::STAT_KEYS as $key) {
                $stats[$side][$key] = (int) $data[$side][$key];
            }
        }

        $game->update(['stats' => $stats]);
        $game->broadcastChange();

        return back();
    }

    public function visibility(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['show_stats' => ['required', 'boolean']]);

        $game->update(['show_stats' => $data['show_stats']]);
        $game->broadcastChange();

        return back();
    }

    /** Polls and reactions on the public page; switching off keeps the votes. */
    public function interactions(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['interactions_enabled' => ['required', 'boolean']]);

        $game->update(['interactions_enabled' => $data['interactions_enabled']]);
        $game->broadcastChange();

        return back();
    }
}
