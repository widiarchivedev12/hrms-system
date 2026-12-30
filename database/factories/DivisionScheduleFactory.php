<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\DivisionSchedule;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DivisionSchedule>
 */
class DivisionScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'division_id' => Division::factory(),
            'weekday' => 1,
            'shift_id' => Shift::factory(),
        ];
    }
}
