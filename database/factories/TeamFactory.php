<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'name' => $city.' FC',
            'short_name' => mb_strtoupper(mb_substr(preg_replace('/[^\pL]/u', '', $city), 0, 3)),
            'city' => $city,
            'coach' => fake()->name('male'),
            'primary_color' => fake()->hexColor(),
            'secondary_color' => '#ffffff',
        ];
    }
}
