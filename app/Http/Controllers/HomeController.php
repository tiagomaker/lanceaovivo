<?php

namespace App\Http\Controllers;

use App\Support\GameLists;
use App\Support\MatchMeta;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        $lists = GameLists::for(null);

        return Inertia::render('Home', [...$lists, 'channel' => null])
            ->withViewData(['meta' => MatchMeta::forHome($lists['live']->count())]);
    }
}
