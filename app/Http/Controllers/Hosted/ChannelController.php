<?php

namespace App\Http\Controllers\Hosted;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Support\GameLists;
use App\Support\MatchMeta;
use Inertia\Inertia;
use Inertia\Response;

/** A channel's public page: its live, upcoming and finished games. */
class ChannelController extends Controller
{
    public function __invoke(Channel $channel): Response
    {
        abort_if($channel->isSuspended(), 404);

        $lists = GameLists::for($channel->id);

        return Inertia::render('Home', [...$lists, 'channel' => $channel->toSummary()])
            ->withViewData(['meta' => MatchMeta::forChannel($channel, $lists['live']->count())]);
    }
}
