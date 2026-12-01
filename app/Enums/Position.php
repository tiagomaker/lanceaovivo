<?php

namespace App\Enums;

enum Position: string
{
    case Goalkeeper = 'GK';
    case Defender = 'DF';
    case Midfielder = 'MF';
    case Forward = 'FW';

    public function label(): string
    {
        return match ($this) {
            self::Goalkeeper => 'Goleiro',
            self::Defender => 'Defensor',
            self::Midfielder => 'Meio-campo',
            self::Forward => 'Atacante',
        };
    }

    public function order(): int
    {
        return match ($this) {
            self::Goalkeeper => 0,
            self::Defender => 1,
            self::Midfielder => 2,
            self::Forward => 3,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $p) => ['value' => $p->value, 'label' => $p->label()], self::cases());
    }
}
