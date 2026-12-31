<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case NeedsReview = 'needs_review';
    case Absent = 'absent';

    /**
     * The name shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::NeedsReview => 'Perlu diperiksa',
            self::Absent => 'Alpa',
        };
    }
}
