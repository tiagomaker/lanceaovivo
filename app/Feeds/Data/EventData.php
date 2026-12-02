<?php

namespace App\Feeds\Data;

use App\Enums\EventType;
use App\Enums\GameStatus;
use Carbon\CarbonImmutable;

/** One lance as the source reported it. */
final readonly class EventData
{
    /**
     * @param  'home'|'away'|null  $side
     * @param  bool  $key  a main lance (goal, card, sub, whistle) rather than a narration line
     */
    public function __construct(
        public string $externalId,
        public EventType $type,
        public ?GameStatus $period,
        public int $minute,
        public ?int $extraMinute = null,
        public ?string $text = null,
        public ?string $side = null,
        public ?PlayerData $player = null,
        public ?PlayerData $relatedPlayer = null,
        public ?CarbonImmutable $at = null,
        public bool $key = true,
    ) {}
}
