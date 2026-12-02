<?php

namespace App\Feeds\Data;

final readonly class LineupData
{
    /**
     * @param  list<string>  $starters  external player ids
     * @param  list<string>  $bench  external player ids
     */
    public function __construct(
        public ?string $formation,
        public array $starters,
        public array $bench,
    ) {}
}
