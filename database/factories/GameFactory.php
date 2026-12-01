<?php

namespace Database\Factories;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'home_team_id' => Team::factory(),
            'away_team_id' => Team::factory(),
            'competition' => 'Copa Serra Gaúcha',
            'round' => 'Rodada '.fake()->numberBetween(1, 10),
            'venue' => 'Estádio '.fake()->lastName(),
            'referee' => fake()->name(),
            'kickoff_at' => now()->addDay()->setTime(19, 0),
            'status' => GameStatus::Scheduled,
            'home_formation' => '4-3-3',
            'away_formation' => '4-4-2',
            'stats' => Game::defaultStats(),
        ];
    }

    public function live(): static
    {
        return $this->state([
            'kickoff_at' => now()->subMinutes(20),
            'status' => GameStatus::FirstHalf,
            'period_started_at' => now()->subMinutes(20),
        ]);
    }

    public function finished(): static
    {
        return $this->state([
            'kickoff_at' => now()->subDays(2),
            'status' => GameStatus::Finished,
        ]);
    }
}
