<?php

namespace Database\Factories;

use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Kantor '.fake()->unique()->numberBetween(1, 9999),
            'starts_at' => '08:00',
            'ends_at' => '17:00',
            'late_tolerance_minutes' => 10,
        ];
    }
}
