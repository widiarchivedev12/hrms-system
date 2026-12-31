<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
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
            'work_date' => '2027-01-04',
            'shift_id' => Shift::factory(),
            'clock_in_at' => '2027-01-04 07:55:00',
            'clock_in_latitude' => -6.2,
            'clock_in_longitude' => 106.8,
            'clock_in_distance_m' => 0,
            'clock_in_selfie_path' => 'selfies/in.jpg',
            'clock_out_at' => '2027-01-04 17:05:00',
            'clock_out_latitude' => -6.2,
            'clock_out_longitude' => 106.8,
            'clock_out_distance_m' => 0,
            'clock_out_selfie_path' => 'selfies/out.jpg',
            'late_minutes' => 0,
            'status' => AttendanceStatus::Present,
        ];
    }

    /**
     * An attendance that still needs HR to look at it.
     */
    public function needsReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AttendanceStatus::NeedsReview,
            'clock_in_distance_m' => 850,
            'clock_in_reason' => 'Kunjungan ke supplier',
        ]);
    }

    /**
     * A work day with no clock-in.
     */
    public function absent(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AttendanceStatus::Absent,
            'clock_in_at' => null,
            'clock_in_latitude' => null,
            'clock_in_longitude' => null,
            'clock_in_distance_m' => null,
            'clock_in_selfie_path' => null,
            'clock_out_at' => null,
            'clock_out_latitude' => null,
            'clock_out_longitude' => null,
            'clock_out_distance_m' => null,
            'clock_out_selfie_path' => null,
        ]);
    }
}
