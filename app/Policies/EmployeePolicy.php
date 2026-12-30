<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Hr, UserRole::Owner);
    }

    /**
     * HR and the owner see everyone; an employee sees only their own record.
     */
    public function view(User $user, Employee $employee): bool
    {
        return $user->hasRole(UserRole::Hr, UserRole::Owner) || $employee->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Hr, UserRole::Owner);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasRole(UserRole::Hr, UserRole::Owner);
    }

    /**
     * Nobody deactivates themselves, and only the owner deactivates an HR account.
     */
    public function deactivate(User $user, Employee $employee): bool
    {
        if ($employee->user_id === $user->id) {
            return false;
        }

        if ($employee->user->role === UserRole::Hr) {
            return $user->hasRole(UserRole::Owner);
        }

        return $user->hasRole(UserRole::Hr, UserRole::Owner);
    }

    /**
     * HR may give the Employee role; only the owner may grant or revoke HR. Nobody is made owner here.
     */
    public function assignRole(User $user, UserRole $role): bool
    {
        return match ($role) {
            UserRole::Employee => $user->hasRole(UserRole::Hr, UserRole::Owner),
            UserRole::Hr => $user->hasRole(UserRole::Owner),
            UserRole::Owner => false,
        };
    }
}
