<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleOverride>
 */
class ScheduleOverrideFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'date' => fake()->date(),
            'shift_id' => Shift::factory(),
        ];
    }
}
