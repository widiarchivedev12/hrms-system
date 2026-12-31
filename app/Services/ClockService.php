<?php

namespace App\Services;

use App\Data\ClockData;
use App\Enums\AttendanceStatus;
use App\Exceptions\ClockException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Clock-in and clock-out rules. The time always comes from the server (`$now`), never from the browser.
 *
 * - Clock-in opens two hours before the shift starts and closes when it ends.
 * - The work date is the date the shift starts, so a night shift stays on one date.
 * - Clock-out completes the open attendance up to six hours after the shift ends.
 * - Outside the nearest active work location's radius a reason is required and HR must review it.
 * - Tapping twice keeps the first time.
 */
class ClockService
{
    private const OPENS_MINUTES_BEFORE_START = 120;

    private const CLOSES_MINUTES_AFTER_END = 360;

    public function __construct(
        private ScheduleResolver $scheduleResolver,
        private GeoDistance $geoDistance,
    ) {}

    public function clockIn(Employee $employee, ClockData $data, CarbonImmutable $now): Attendance
    {
        [$workDate, $shift, $startsAt] = $this->currentShift($employee, $now);

        $existing = $this->attendanceOn($employee, $workDate);

        if ($existing?->clock_in_at !== null) {
            return $existing;
        }

        $distanceMeters = $this->distanceToWorkplace($data);
        $isOutside = $distanceMeters > $this->nearestRadius($data);

        $attributes = [
            'shift_id' => $shift->id,
            'clock_in_at' => $now,
            'clock_in_latitude' => $data->latitude,
            'clock_in_longitude' => $data->longitude,
            'clock_in_distance_m' => $distanceMeters,
            'clock_in_selfie_path' => $data->selfiePath,
            'clock_in_reason' => $isOutside ? $data->trimmedReason() : null,
            'late_minutes' => $this->lateMinutes($shift, $startsAt, $now),
            'status' => $isOutside ? AttendanceStatus::NeedsReview : AttendanceStatus::Present,
        ];

        if ($existing !== null) {
            $existing->fill($attributes)->save();

            return $existing;
        }

        try {
            return Attendance::query()->create([
                'employee_id' => $employee->id,
                'work_date' => $workDate->toDateString(),
                ...$attributes,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->attendanceOn($employee, $workDate)
                ?? throw new \LogicException('Attendance vanished after a duplicate insert.');
        }
    }

    public function clockOut(Employee $employee, ClockData $data, CarbonImmutable $now): Attendance
    {
        $attendance = $this->attendanceInClockOutWindow($employee, $now)
            ?? throw ClockException::notClockedIn();

        if ($attendance->clock_out_at !== null) {
            return $attendance;
        }

        $distanceMeters = $this->distanceToWorkplace($data);
        $isOutside = $distanceMeters > $this->nearestRadius($data);

        $attendance->fill([
            'clock_out_at' => $now,
            'clock_out_latitude' => $data->latitude,
            'clock_out_longitude' => $data->longitude,
            'clock_out_distance_m' => $distanceMeters,
            'clock_out_selfie_path' => $data->selfiePath,
            'clock_out_reason' => $isOutside ? $data->trimmedReason() : null,
        ]);

        if ($isOutside) {
            $attendance->status = AttendanceStatus::NeedsReview;
        }

        $attendance->save();

        return $attendance;
    }

    /**
     * The attendance that is clocked in but not yet clocked out, while clock-out is still allowed.
     */
    public function openAttendance(Employee $employee, CarbonImmutable $now): ?Attendance
    {
        $attendance = $this->attendanceInClockOutWindow($employee, $now);

        return $attendance?->clock_out_at === null ? $attendance : null;
    }

    /**
     * Find the shift whose clock-in window contains now: today's first, then yesterday's night shift.
     *
     * @return array{CarbonImmutable, Shift, CarbonImmutable}
     */
    private function currentShift(Employee $employee, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $todaysShift = null;

        foreach ([$today, $today->subDay()] as $workDate) {
            $shift = $this->scheduleResolver->shiftFor($employee, $workDate);

            if ($shift === null) {
                continue;
            }

            [$startsAt, $endsAt] = $this->shiftBounds($workDate, $shift);
            $opensAt = $startsAt->subMinutes(self::OPENS_MINUTES_BEFORE_START);

            if ($now->gte($opensAt) && $now->lte($endsAt)) {
                return [$workDate, $shift, $startsAt];
            }

            if ($workDate->equalTo($today)) {
                $todaysShift = [$opensAt, $endsAt];
            }
        }

        if ($todaysShift === null) {
            throw ClockException::notAWorkDay();
        }

        [$opensAt] = $todaysShift;

        throw $now->lt($opensAt) ? ClockException::tooEarly($opensAt->format('H:i')) : ClockException::shiftOver();
    }

    /**
     * The latest attendance from today or yesterday that is clocked in and whose clock-out window has not closed.
     */
    private function attendanceInClockOutWindow(Employee $employee, CarbonImmutable $now): ?Attendance
    {
        $today = $now->startOfDay();

        /** @var Collection<int, Attendance> $candidates */
        $candidates = Attendance::query()
            ->with('shift')
            ->whereBelongsTo($employee)
            ->whereNotNull('clock_in_at')
            ->where('work_date', '>=', $today->subDay()->toDateString())
            ->where('work_date', '<', $today->addDay()->toDateString())
            ->orderByDesc('work_date')
            ->get();

        return $candidates->first(function (Attendance $attendance) use ($now): bool {
            if ($attendance->shift === null) {
                return false;
            }

            [, $endsAt] = $this->shiftBounds(CarbonImmutable::parse($attendance->work_date->toDateString()), $attendance->shift);

            return $now->lte($endsAt->addMinutes(self::CLOSES_MINUTES_AFTER_END));
        });
    }

    /**
     * Start and end of the shift on the work date. A shift that does not end after it starts ends the next day.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function shiftBounds(CarbonImmutable $workDate, Shift $shift): array
    {
        $startsAt = CarbonImmutable::parse("{$workDate->toDateString()} {$shift->starts_at}");
        $endsAt = CarbonImmutable::parse("{$workDate->toDateString()} {$shift->ends_at}");

        if ($endsAt->lte($startsAt)) {
            $endsAt = $endsAt->addDay();
        }

        return [$startsAt, $endsAt];
    }

    /**
     * Zero until start + tolerance has passed (by the minute); after that, minutes counted from the start.
     */
    private function lateMinutes(Shift $shift, CarbonImmutable $startsAt, CarbonImmutable $now): int
    {
        $clockInMinute = $now->startOfMinute();

        if ($clockInMinute->lte($startsAt->addMinutes($shift->late_tolerance_minutes))) {
            return 0;
        }

        return (int) $startsAt->diffInMinutes($clockInMinute);
    }

    /**
     * Distance in whole meters to the nearest active work location. Refuses when outside it without a reason.
     */
    private function distanceToWorkplace(ClockData $data): int
    {
        $nearest = $this->nearestLocation($data);
        $distanceMeters = (int) round($this->distanceTo($nearest, $data));

        if ($distanceMeters > $nearest->radius_m && $data->trimmedReason() === null) {
            throw ClockException::outsideArea($distanceMeters);
        }

        return $distanceMeters;
    }

    private function nearestRadius(ClockData $data): int
    {
        return $this->nearestLocation($data)->radius_m;
    }

    private function nearestLocation(ClockData $data): WorkLocation
    {
        $locations = WorkLocation::query()->where('is_active', true)->get();

        return $locations->sortBy(fn (WorkLocation $location): float => $this->distanceTo($location, $data))->first()
            ?? throw ClockException::noWorkLocation();
    }

    private function distanceTo(WorkLocation $location, ClockData $data): float
    {
        return $this->geoDistance->meters($location->latitude, $location->longitude, $data->latitude, $data->longitude);
    }

    private function attendanceOn(Employee $employee, CarbonImmutable $workDate): ?Attendance
    {
        return Attendance::query()
            ->whereBelongsTo($employee)
            ->whereDate('work_date', $workDate->toDateString())
            ->first();
    }
}
