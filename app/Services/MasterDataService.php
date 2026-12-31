<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\WorkLocation;
use Illuminate\Support\Facades\DB;

/**
 * Saves the reference data that schedules and attendance are built on:
 * divisions with their weekly pattern, shifts, work locations, and holidays.
 */
class MasterDataService
{
    /**
     * Create or update a division and replace its weekly pattern.
     *
     * @param  array<int, int|null>  $shiftIdsByWeekday  ISO weekday (1-7) => shift id, null = day off
     */
    public function saveDivision(?Division $division, string $name, bool $isActive, array $shiftIdsByWeekday): Division
    {
        return DB::transaction(function () use ($division, $name, $isActive, $shiftIdsByWeekday): Division {
            $division ??= new Division;
            $division->fill(['name' => $name, 'is_active' => $isActive])->save();

            $division->schedules()->delete();

            foreach ($shiftIdsByWeekday as $weekday => $shiftId) {
                if ($shiftId !== null) {
                    $division->schedules()->create(['weekday' => $weekday, 'shift_id' => $shiftId]);
                }
            }

            return $division;
        });
    }

    /**
     * @param  array{name: string, starts_at: string, ends_at: string, late_tolerance_minutes: int}  $attributes
     */
    public function saveShift(?Shift $shift, array $attributes): Shift
    {
        $shift ??= new Shift;
        $shift->fill($attributes)->save();

        return $shift;
    }

    /**
     * Delete a shift unless a schedule still points at it.
     *
     * @return bool false when the shift is in use and was kept
     */
    public function deleteShift(Shift $shift): bool
    {
        if ($this->shiftIsInUse($shift)) {
            return false;
        }

        $shift->delete();

        return true;
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float, radius_m: int, is_active: bool}  $attributes
     */
    public function saveWorkLocation(?WorkLocation $location, array $attributes): WorkLocation
    {
        $location ??= new WorkLocation;
        $location->fill($attributes)->save();

        return $location;
    }

    public function addHoliday(string $date, string $description): Holiday
    {
        return Holiday::query()->create(['date' => $date, 'description' => $description]);
    }

    public function deleteHoliday(Holiday $holiday): void
    {
        $holiday->delete();
    }

    private function shiftIsInUse(Shift $shift): bool
    {
        return $shift->divisionSchedules()->exists()
            || $shift->scheduleOverrides()->exists()
            || $shift->attendances()->exists();
    }
}
