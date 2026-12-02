<?php

namespace App\Feeds;

use App\Feeds\Data\FeedReference;
use App\Feeds\Data\MatchListing;
use App\Feeds\Data\MatchSnapshot;
use App\Feeds\Data\PlayerData;
use Carbon\CarbonImmutable;

interface FeedProvider
{
    public function key(): string;

    /**
     * Fixtures of one competition on one local day.
     *
     * @return list<MatchListing>
     *
     * @throws FeedException
     */
    public function matches(string $league, CarbonImmutable $day): array;

    /** The match a pasted link points to, or null when the link isn't from this source. */
    public function resolveUrl(string $url): ?FeedReference;

    /**
     * @param  string|null  $url  the link the narrator pasted, for sources that read the match page itself
     *
     * @throws FeedException
     */
    public function fetch(string $externalId, ?string $league = null, ?string $url = null): MatchSnapshot;

    /**
     * A club's full squad, used when a match is imported before lineups are out.
     * Sources without one return an empty list.
     *
     * @return list<PlayerData>
     */
    public function squad(string $teamExternalId, ?string $league = null): array;
}
