<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row per employee per work date. A night shift belongs to the date it starts.
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property int|null $shift_id
 * @property CarbonImmutable|null $clock_in_at
 * @property float|null $clock_in_latitude
 * @property float|null $clock_in_longitude
 * @property int|null $clock_in_distance_m
 * @property string|null $clock_in_selfie_path
 * @property string|null $clock_in_reason
 * @property CarbonImmutable|null $clock_out_at
 * @property float|null $clock_out_latitude
 * @property float|null $clock_out_longitude
 * @property int|null $clock_out_distance_m
 * @property string|null $clock_out_selfie_path
 * @property string|null $clock_out_reason
 * @property int $late_minutes
 * @property AttendanceStatus $status
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'employee_id', 'work_date', 'shift_id',
    'clock_in_at', 'clock_in_latitude', 'clock_in_longitude', 'clock_in_distance_m', 'clock_in_selfie_path', 'clock_in_reason',
    'clock_out_at', 'clock_out_latitude', 'clock_out_longitude', 'clock_out_distance_m', 'clock_out_selfie_path', 'clock_out_reason',
    'late_minutes', 'status', 'review_note', 'reviewed_by', 'reviewed_at',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'clock_in_at' => 'immutable_datetime',
            'clock_out_at' => 'immutable_datetime',
            'clock_in_latitude' => 'float',
            'clock_in_longitude' => 'float',
            'clock_out_latitude' => 'float',
            'clock_out_longitude' => 'float',
            'clock_in_distance_m' => 'integer',
            'clock_out_distance_m' => 'integer',
            'late_minutes' => 'integer',
            'status' => AttendanceStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
