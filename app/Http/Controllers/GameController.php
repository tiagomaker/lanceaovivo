<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    public function show(Game $game): Response
    {
        return Inertia::render('games/Show', [
            'game' => $game->toPayload(),
        ]);
    }
}
