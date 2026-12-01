<?php

namespace App\Enums;

/** Outline of the drawn crest. The SVG paths live in resources/js/lib/crest.ts. */
enum CrestShape: string
{
    case Classic = 'classic';
    case Round = 'round';
    case Iberian = 'iberian';
    case Hexagon = 'hexagon';
    case Square = 'square';
    case Crown = 'crown';

    public function label(): string
    {
        return match ($this) {
            self::Classic => 'Clássico',
            self::Round => 'Redondo',
            self::Iberian => 'Base redonda',
            self::Hexagon => 'Hexágono',
            self::Square => 'Emblema',
            self::Crown => 'Coroa',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
