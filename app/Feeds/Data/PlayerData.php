<?php

namespace App\Feeds\Data;

use App\Enums\Position;

final readonly class PlayerData
{
    public function __construct(
        public string $externalId,
        public string $name,
        public ?int $number = null,
        public ?Position $position = null,
    ) {}
}
