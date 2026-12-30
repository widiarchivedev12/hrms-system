<?php

namespace App\Enums;

enum UserRole: string
{
    case Employee = 'employee';
    case Hr = 'hr';
    case Owner = 'owner';

    /**
     * The name shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Karyawan',
            self::Hr => 'HR',
            self::Owner => 'Pemilik',
        };
    }
}
