<?php

namespace App\Feeds\Data;

/** Which match on which source a pasted link points to. */
final readonly class FeedReference
{
    public function __construct(
        public string $provider,
        public string $externalId,
        public ?string $league = null,
        public ?string $url = null,
    ) {}
}
