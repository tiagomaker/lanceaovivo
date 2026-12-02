<?php

namespace App\Feeds\Data;

use Carbon\CarbonImmutable;

/** A match on a source's fixture list, before it is imported. */
final readonly class MatchListing
{
    /**
     * @param  'pre'|'in'|'post'  $state
     * @param  array{id: string, name: string, short_name: string, logo: string|null, score: int|null}  $home
     * @param  array{id: string, name: string, short_name: string, logo: string|null, score: int|null}  $away
     */
    public function __construct(
        public string $provider,
        public string $externalId,
        public string $league,
        public CarbonImmutable $kickoffAt,
        public string $state,
        public string $statusLabel,
        public array $home,
        public array $away,
        public ?string $venue = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'external_id' => $this->externalId,
            'league' => $this->league,
            'kickoff_at' => $this->kickoffAt->toIso8601String(),
            'state' => $this->state,
            'status_label' => $this->statusLabel,
            'home' => $this->home,
            'away' => $this->away,
            'venue' => $this->venue,
        ];
    }
}
