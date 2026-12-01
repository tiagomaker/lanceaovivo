<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Support\MatchShareImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * The picture shown in link previews of a match. The URL carries a version
 * (?v=) that changes with the score, so previews can be cached while the
 * match is still fresh in the browser of whoever is checking it.
 */
class GameShareImageController extends Controller
{
    public function __invoke(Game $game): Response|RedirectResponse
    {
        if (! extension_loaded('gd')) {
            return redirect('/og-image.png');
        }

        $maxAge = $game->status->isLive() ? 60 : 3600;

        return response(MatchShareImage::forGame($game), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => "public, max-age={$maxAge}",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
