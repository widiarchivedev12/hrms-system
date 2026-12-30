<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'division_id' => Division::factory(),
            'employee_number' => fake()->unique()->numerify('EMP-#####'),
            'position' => fake()->jobTitle(),
            'joined_at' => '2026-01-01',
            'left_at' => null,
        ];
    }
}
