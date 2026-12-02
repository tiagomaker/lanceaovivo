<?php

namespace App\Feeds\Data;

final readonly class TeamData
{
    /** @param  list<PlayerData>  $players  everyone the source listed for this match (starters and bench) */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $shortName,
        public ?string $primaryColor = null,
        public ?string $secondaryColor = null,
        public ?string $logoUrl = null,
        public array $players = [],
    ) {}
}
