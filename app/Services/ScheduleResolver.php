<?php

namespace App\Services;

use App\Models\DivisionSchedule;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Decides which shift an employee works on a date.
 *
 * Order: outside employment there is no shift; then the employee's own override
 * (a null shift is a day off); then holidays; then the division's weekly pattern.
 * Overrides win over holidays so Warehouse can still be scheduled on a holiday.
 */
class ScheduleResolver
{
    /**
     * The shift for the date, or null when it is not a work day.
     */
    public function shiftFor(Employee $employee, CarbonImmutable $date): ?Shift
    {
        return $this->resolve(
            $employee,
            $date,
            $this->overridesBetween($employee, $date, $date),
            $this->holidaysBetween($date, $date),
            $this->weeklyShifts($employee),
        );
    }

    /**
     * Every work date in the inclusive range, as `Y-m-d` strings.
     *
     * @return list<string>
     */
    public function workDates(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $overrides = $this->overridesBetween($employee, $from, $to);
        $holidays = $this->holidaysBetween($from, $to);
        $weeklyShifts = $this->weeklyShifts($employee);

        $workDates = [];

        for ($date = $from->startOfDay(); $date->lte($to); $date = $date->addDay()) {
            if ($this->resolve($employee, $date, $overrides, $holidays, $weeklyShifts) !== null) {
                $workDates[] = $date->toDateString();
            }
        }

        return $workDates;
    }

    /**
     * @param  Collection<string, ScheduleOverride>  $overrides  keyed by `Y-m-d`
     * @param  Collection<string, string>  $holidays  keyed by `Y-m-d`
     * @param  Collection<int, DivisionSchedule>  $weeklyShifts  keyed by ISO weekday
     */
    private function resolve(
        Employee $employee,
        CarbonImmutable $date,
        Collection $overrides,
        Collection $holidays,
        Collection $weeklyShifts,
    ): ?Shift {
        if (! $employee->isEmployedOn($date)) {
            return null;
        }

        $day = $date->toDateString();

        if ($overrides->has($day)) {
            return $overrides->get($day)?->shift;
        }

        if ($holidays->has($day)) {
            return null;
        }

        return $weeklyShifts->get($date->isoWeekday())?->shift;
    }

    /**
     * @return Collection<string, ScheduleOverride>
     */
    private function overridesBetween(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return ScheduleOverride::query()
            ->with('shift')
            ->whereBelongsTo($employee)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->addDay()->toDateString())
            ->get()
            ->keyBy(fn (ScheduleOverride $override): string => $override->date->toDateString());
    }

    /**
     * @return Collection<string, string>
     */
    private function holidaysBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Holiday::query()
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->addDay()->toDateString())
            ->get()
            ->mapWithKeys(fn (Holiday $holiday): array => [$holiday->date->toDateString() => $holiday->description]);
    }

    /**
     * @return Collection<int, DivisionSchedule>
     */
    private function weeklyShifts(Employee $employee): Collection
    {
        return DivisionSchedule::query()
            ->with('shift')
            ->where('division_id', $employee->division_id)
            ->get()
            ->keyBy('weekday');
    }
}
