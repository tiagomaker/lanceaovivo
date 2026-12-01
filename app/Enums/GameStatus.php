<?php

namespace App\Enums;

enum GameStatus: string
{
    case Scheduled = 'scheduled';
    case FirstHalf = 'first_half';
    case HalfTime = 'half_time';
    case SecondHalf = 'second_half';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Pré-jogo',
            self::FirstHalf => '1º tempo',
            self::HalfTime => 'Intervalo',
            self::SecondHalf => '2º tempo',
            self::Finished => 'Encerrado',
        };
    }

    public function isLive(): bool
    {
        return in_array($this, [self::FirstHalf, self::HalfTime, self::SecondHalf], true);
    }

    public function isRunning(): bool
    {
        return in_array($this, [self::FirstHalf, self::SecondHalf], true);
    }

    /** Minute the clock starts counting from in this period. */
    public function baseMinute(): int
    {
        return $this === self::SecondHalf ? 45 : 0;
    }

    /** Narration that is automatically written when the match moves into this status. */
    public function whistleText(): ?string
    {
        return match ($this) {
            self::FirstHalf => 'Rola a bola! Começa a partida.',
            self::HalfTime => 'Fim do primeiro tempo.',
            self::SecondHalf => 'Bola rolando para o segundo tempo!',
            self::Finished => 'Fim de jogo! O árbitro apita o encerramento da partida.',
            default => null,
        };
    }
}
