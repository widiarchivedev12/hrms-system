<?php

namespace Tests\Feature;

use App\Data\ClockData;
use App\Enums\AttendanceStatus;
use App\Exceptions\ClockException;
use App\Models\Attendance;
use App\Models\Division;
use App\Models\DivisionSchedule;
use App\Models\Employee;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use App\Models\WorkLocation;
use App\Services\ClockService;
use App\Services\MasterDataService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sample shift 08:00-17:00 with 10 minutes tolerance, Monday-Friday.
 * 2027-01-04 is a Monday and 2027-01-09 a Saturday.
 */
class ClockServiceTest extends TestCase
{
    use RefreshDatabase;

    private const OFFICE_LATITUDE = -6.2;

    private const OFFICE_LONGITUDE = 106.8;

    private Employee $employee;

    private Shift $officeShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officeShift = Shift::factory()->create(['starts_at' => '08:00', 'ends_at' => '17:00', 'late_tolerance_minutes' => 10]);
        $division = Division::factory()->create();

        foreach (range(1, 5) as $weekday) {
            DivisionSchedule::factory()->create(['division_id' => $division->id, 'weekday' => $weekday, 'shift_id' => $this->officeShift->id]);
        }

        $this->employee = Employee::factory()->for($division)->create(['joined_at' => '2026-01-01']);

        WorkLocation::factory()->create([
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
            'radius_m' => 100,
        ]);
    }

    public function test_clock_in_inside_radius_is_present(): void
    {
        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));

        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        $this->assertSame('2027-01-04', $attendance->work_date->toDateString());
        $this->assertSame('2027-01-04 07:55:00', $attendance->clock_in_at->toDateTimeString());
        $this->assertSame($this->officeShift->id, $attendance->shift_id);
        $this->assertSame(0, $attendance->late_minutes);
        $this->assertSame(0, $attendance->clock_in_distance_m);
        $this->assertSame('selfies/in.jpg', $attendance->clock_in_selfie_path);
    }

    public function test_clock_in_outside_radius_requires_reason(): void
    {
        try {
            $this->service()->clockIn($this->employee, $this->farAway(), $this->at('2027-01-04 07:55'));
            $this->fail('Clocking in outside the radius without a reason must be refused.');
        } catch (ClockException $exception) {
            $this->assertTrue($exception->requiresReason);
        }

        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_clock_in_outside_radius_with_reason_needs_review(): void
    {
        $attendance = $this->service()->clockIn($this->employee, $this->farAway('Kunjungan ke supplier'), $this->at('2027-01-04 07:55'));

        $this->assertSame(AttendanceStatus::NeedsReview, $attendance->status);
        $this->assertSame('Kunjungan ke supplier', $attendance->clock_in_reason);
        $this->assertGreaterThan(100, $attendance->clock_in_distance_m);
    }

    public function test_0810_is_not_late(): void
    {
        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 08:10:59'));

        $this->assertSame(0, $attendance->late_minutes);
    }

    public function test_0811_is_eleven_minutes_late(): void
    {
        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 08:11'));

        $this->assertSame(11, $attendance->late_minutes);
    }

    public function test_cannot_clock_in_on_day_off(): void
    {
        $this->expectException(ClockException::class);

        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-09 08:00'));
    }

    public function test_cannot_clock_in_before_0600(): void
    {
        try {
            $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 05:59'));
            $this->fail('Clocking in more than two hours before the shift must be refused.');
        } catch (ClockException) {
            // expected
        }

        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 06:00'));
        $this->assertSame('2027-01-04', $attendance->work_date->toDateString());
    }

    public function test_cannot_clock_in_after_shift_ends(): void
    {
        $this->expectException(ClockException::class);

        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 17:01'));
    }

    public function test_second_clock_in_keeps_first_time(): void
    {
        $first = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));
        $second = $this->service()->clockIn($this->employee, $this->farAway('lupa'), $this->at('2027-01-04 08:30'));

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Attendance::query()->count());
        $this->assertSame('2027-01-04 07:55:00', $second->clock_in_at->toDateTimeString());
        $this->assertSame(AttendanceStatus::Present, $second->status);
    }

    public function test_simultaneous_clock_in_returns_the_row_that_won(): void
    {
        Attendance::creating(function (Attendance $attendance): void {
            DB::table('attendances')->insert([
                'employee_id' => $attendance->employee_id,
                'work_date' => $attendance->getAttributes()['work_date'],
                'shift_id' => $attendance->shift_id,
                'clock_in_at' => '2027-01-04 07:54:00',
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));

        $this->assertSame(1, Attendance::query()->count());
        $this->assertSame('2027-01-04 07:54:00', $attendance->clock_in_at->toDateTimeString());
    }

    public function test_clock_out_completes_open_attendance(): void
    {
        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));

        $this->assertNotNull($this->service()->openAttendance($this->employee, $this->at('2027-01-04 17:05')));

        $attendance = $this->service()->clockOut($this->employee, $this->atOffice('selfies/out.jpg'), $this->at('2027-01-04 17:05'));

        $this->assertSame('2027-01-04 17:05:00', $attendance->clock_out_at->toDateTimeString());
        $this->assertSame('selfies/out.jpg', $attendance->clock_out_selfie_path);
        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        $this->assertNull($this->service()->openAttendance($this->employee, $this->at('2027-01-04 17:06')));
    }

    public function test_second_clock_out_keeps_first_time(): void
    {
        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));
        $this->service()->clockOut($this->employee, $this->atOffice('selfies/out.jpg'), $this->at('2027-01-04 17:05'));

        $attendance = $this->service()->clockOut($this->employee, $this->farAway('lupa', 'selfies/out-2.jpg'), $this->at('2027-01-04 17:20'));

        $this->assertSame('2027-01-04 17:05:00', $attendance->clock_out_at->toDateTimeString());
        $this->assertSame('selfies/out.jpg', $attendance->clock_out_selfie_path);
        $this->assertSame(AttendanceStatus::Present, $attendance->status);
    }

    public function test_clock_out_without_clock_in_is_refused(): void
    {
        $this->expectException(ClockException::class);

        $this->service()->clockOut($this->employee, $this->atOffice(), $this->at('2027-01-04 17:05'));
    }

    public function test_clock_out_more_than_six_hours_after_shift_end_is_refused(): void
    {
        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));

        $this->expectException(ClockException::class);

        $this->service()->clockOut($this->employee, $this->atOffice(), $this->at('2027-01-04 23:01'));
    }

    public function test_clock_out_outside_radius_with_reason_needs_review(): void
    {
        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));

        $attendance = $this->service()->clockOut($this->employee, $this->farAway('Antar barang', 'selfies/out.jpg'), $this->at('2027-01-04 17:05'));

        $this->assertSame(AttendanceStatus::NeedsReview, $attendance->status);
        $this->assertSame('Antar barang', $attendance->clock_out_reason);
    }

    public function test_night_shift_clock_out_after_midnight_uses_start_date(): void
    {
        $this->giveNightShiftOn('2027-01-04');

        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 21:50'));
        $attendance = $this->service()->clockOut($this->employee, $this->atOffice(), $this->at('2027-01-05 06:05'));

        $this->assertSame('2027-01-04', $attendance->work_date->toDateString());
        $this->assertSame('2027-01-05 06:05:00', $attendance->clock_out_at->toDateTimeString());
        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_night_shift_clock_in_after_midnight_uses_start_date(): void
    {
        $this->giveNightShiftOn('2027-01-04');

        $attendance = $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-05 00:30'));

        $this->assertSame('2027-01-04', $attendance->work_date->toDateString());
        $this->assertSame(150, $attendance->late_minutes);
    }

    public function test_shift_used_by_attendance_cannot_be_deleted(): void
    {
        $this->service()->clockIn($this->employee, $this->atOffice(), $this->at('2027-01-04 07:55'));
        DivisionSchedule::query()->delete();

        $this->assertFalse(app(MasterDataService::class)->deleteShift($this->officeShift));
        $this->assertModelExists($this->officeShift);
    }

    private function giveNightShiftOn(string $date): void
    {
        $nightShift = Shift::factory()->create(['starts_at' => '22:00', 'ends_at' => '06:00', 'late_tolerance_minutes' => 10]);

        ScheduleOverride::factory()->create([
            'employee_id' => $this->employee->id,
            'date' => $date,
            'shift_id' => $nightShift->id,
        ]);
    }

    private function service(): ClockService
    {
        return app(ClockService::class);
    }

    private function at(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'Asia/Jakarta');
    }

    private function atOffice(string $selfiePath = 'selfies/in.jpg'): ClockData
    {
        return new ClockData(self::OFFICE_LATITUDE, self::OFFICE_LONGITUDE, $selfiePath);
    }

    private function farAway(?string $reason = null, string $selfiePath = 'selfies/in.jpg'): ClockData
    {
        return new ClockData(self::OFFICE_LATITUDE + 0.01, self::OFFICE_LONGITUDE, $selfiePath, $reason);
    }
}
