<?php

namespace App\Http\Controllers;

use App\News\FootballNews;
use App\Support\LiveCache;
use App\Support\MatchMeta;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        $lists = LiveCache::lists(null);

        return Inertia::render('Home', [
            ...$lists,
            'channel' => null,
            // After the page shows: the first fetch of the feeds can take seconds.
            'news' => Inertia::defer(fn () => array_slice(app(FootballNews::class)->items(), 0, 6), 'news', rescue: true),
        ])->withViewData(['meta' => MatchMeta::forHome($lists['live']->count())]);
    }
}
