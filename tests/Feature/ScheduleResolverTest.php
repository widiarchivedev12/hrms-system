<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\DivisionSchedule;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use App\Services\ScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleResolverTest extends TestCase
{
    use RefreshDatabase;

    private Shift $officeShift;

    private Employee $employee;

    private ScheduleResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officeShift = Shift::factory()->create(['starts_at' => '08:00', 'ends_at' => '17:00']);
        $division = Division::factory()->create();

        foreach (range(1, 5) as $weekday) {
            DivisionSchedule::factory()->create([
                'division_id' => $division->id,
                'weekday' => $weekday,
                'shift_id' => $this->officeShift->id,
            ]);
        }

        $this->employee = Employee::factory()->create([
            'division_id' => $division->id,
            'joined_at' => '2026-01-01',
        ]);

        $this->resolver = app(ScheduleResolver::class);
    }

    public function test_uses_division_weekly_schedule(): void
    {
        $this->assertTrue($this->officeShift->is($this->resolver->shiftFor($this->employee, $this->date('2027-01-04'))));
        $this->assertNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-09')));
    }

    public function test_override_replaces_division_shift(): void
    {
        $nightShift = Shift::factory()->create(['starts_at' => '22:00', 'ends_at' => '06:00']);
        ScheduleOverride::factory()->create([
            'employee_id' => $this->employee->id,
            'date' => '2027-01-04',
            'shift_id' => $nightShift->id,
        ]);

        $this->assertTrue($nightShift->is($this->resolver->shiftFor($this->employee, $this->date('2027-01-04'))));
    }

    public function test_override_with_null_shift_is_day_off(): void
    {
        ScheduleOverride::factory()->create([
            'employee_id' => $this->employee->id,
            'date' => '2027-01-04',
            'shift_id' => null,
        ]);

        $this->assertNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-04')));
    }

    public function test_holiday_is_not_a_work_day(): void
    {
        Holiday::factory()->create(['date' => '2027-01-04']);

        $this->assertNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-04')));
    }

    public function test_override_wins_over_holiday(): void
    {
        Holiday::factory()->create(['date' => '2027-01-04']);
        ScheduleOverride::factory()->create([
            'employee_id' => $this->employee->id,
            'date' => '2027-01-04',
            'shift_id' => $this->officeShift->id,
        ]);

        $this->assertTrue($this->officeShift->is($this->resolver->shiftFor($this->employee, $this->date('2027-01-04'))));
    }

    public function test_no_shift_before_join_date_or_after_leave_date(): void
    {
        $this->employee->update(['joined_at' => '2027-01-05', 'left_at' => '2027-01-06']);

        $this->assertNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-04')));
        $this->assertNotNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-05')));
        $this->assertNotNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-06')));
        $this->assertNull($this->resolver->shiftFor($this->employee, $this->date('2027-01-07')));
    }

    public function test_work_dates_lists_only_days_with_a_shift(): void
    {
        Holiday::factory()->create(['date' => '2027-01-06']);
        ScheduleOverride::factory()->create([
            'employee_id' => $this->employee->id,
            'date' => '2027-01-09',
            'shift_id' => $this->officeShift->id,
        ]);

        $workDates = $this->resolver->workDates($this->employee, $this->date('2027-01-04'), $this->date('2027-01-10'));

        $this->assertSame(['2027-01-04', '2027-01-05', '2027-01-07', '2027-01-08', '2027-01-09'], $workDates);
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }
}
