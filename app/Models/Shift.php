<?php

namespace App\Models;

use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Times are exposed as "H:i". A shift whose end is not after its start ends the next day.
 *
 * @property int $id
 * @property string $name
 * @property string $starts_at
 * @property string $ends_at
 * @property int $late_tolerance_minutes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'starts_at', 'ends_at', 'late_tolerance_minutes'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function startsAt(): Attribute
    {
        return $this->clockTime();
    }

    /**
     * @return Attribute<string, string>
     */
    protected function endsAt(): Attribute
    {
        return $this->clockTime();
    }

    /**
     * @return HasMany<DivisionSchedule, $this>
     */
    public function divisionSchedules(): HasMany
    {
        return $this->hasMany(DivisionSchedule::class);
    }

    /**
     * @return HasMany<ScheduleOverride, $this>
     */
    public function scheduleOverrides(): HasMany
    {
        return $this->hasMany(ScheduleOverride::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Store times as "H:i:s" and read them back as "H:i", whatever the database returns.
     *
     * @return Attribute<string, string>
     */
    private function clockTime(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => substr($value, 0, 5),
            set: fn (string $value): string => substr($value, 0, 5).':00',
        );
    }
}
