<?php

namespace Database\Factories;

use App\Enums\Position;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->firstName('male').' '.fake()->lastName(),
            'number' => fake()->numberBetween(1, 99),
            'position' => fake()->randomElement(Position::cases()),
        ];
    }

    public function position(Position $position): static
    {
        return $this->state(['position' => $position]);
    }
}
