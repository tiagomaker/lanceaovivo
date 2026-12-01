<?php

namespace App\Enums;

enum EventType: string
{
    case Comment = 'comment';
    case Goal = 'goal';
    case PenaltyGoal = 'penalty_goal';
    case OwnGoal = 'own_goal';
    case PenaltyMissed = 'penalty_missed';
    case YellowCard = 'yellow_card';
    case SecondYellow = 'second_yellow';
    case RedCard = 'red_card';
    case Substitution = 'substitution';
    case Chance = 'chance';
    case Save = 'save';
    case Var = 'var';
    case Injury = 'injury';
    case Whistle = 'whistle';

    public function label(): string
    {
        return match ($this) {
            self::Comment => 'Narração',
            self::Goal => 'Gol',
            self::PenaltyGoal => 'Gol de pênalti',
            self::OwnGoal => 'Gol contra',
            self::PenaltyMissed => 'Pênalti perdido',
            self::YellowCard => 'Cartão amarelo',
            self::SecondYellow => 'Segundo amarelo',
            self::RedCard => 'Cartão vermelho',
            self::Substitution => 'Substituição',
            self::Chance => 'Chance',
            self::Save => 'Defesa',
            self::Var => 'VAR',
            self::Injury => 'Atendimento',
            self::Whistle => 'Apito',
        };
    }

    public function isGoal(): bool
    {
        return in_array($this, [self::Goal, self::PenaltyGoal, self::OwnGoal], true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $type) {
            if ($type !== self::Whistle) {
                $options[] = ['value' => $type->value, 'label' => $type->label()];
            }
        }

        return $options;
    }
}
