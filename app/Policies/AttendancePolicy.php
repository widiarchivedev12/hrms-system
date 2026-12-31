<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    /**
     * HR and the owner see every attendance; an employee sees only their own, selfies included.
     */
    public function view(User $user, Attendance $attendance): bool
    {
        return $user->hasRole(UserRole::Hr, UserRole::Owner)
            || $attendance->employee->user_id === $user->id;
    }
}
