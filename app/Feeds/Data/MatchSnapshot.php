<?php

namespace App\Feeds\Data;

use App\Enums\GameStatus;
use Carbon\CarbonImmutable;

/** Everything a source knows about a match at one moment. */
final readonly class MatchSnapshot
{
    /**
     * @param  list<EventData>  $events
     * @param  array{home: LineupData|null, away: LineupData|null}  $lineups
     * @param  array{home: array<string, int>, away: array<string, int>}|null  $stats
     */
    public function __construct(
        public string $externalId,
        public TeamData $home,
        public TeamData $away,
        public ?GameStatus $status = null,
        public ?CarbonImmutable $kickoffAt = null,
        public ?CarbonImmutable $periodStartedAt = null,
        public ?int $minute = null,
        public ?int $homeScore = null,
        public ?int $awayScore = null,
        public ?string $league = null,
        public ?string $competition = null,
        public ?string $round = null,
        public ?string $venue = null,
        public ?string $referee = null,
        public array $events = [],
        public array $lineups = ['home' => null, 'away' => null],
        public ?array $stats = null,
        public ?string $publicUrl = null,
    ) {}
}
