<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\ScheduleOverride;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Creates and maintains employee records together with their login accounts.
 * Every change is authorized against the current user and recorded in the activity log.
 */
class EmployeeService
{
    /** Fields that live on the user account rather than the employee record. */
    private const USER_FIELDS = ['name', 'email', 'role'];

    /** Fields that live on the employee record. */
    private const EMPLOYEE_FIELDS = ['employee_number', 'division_id', 'position', 'joined_at'];

    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Create the login account and employee record in one transaction, then email a link to set the password.
     *
     * @param  array{name: string, email: string, employee_number: string, division_id: int, position: string, joined_at: string, role?: UserRole}  $data
     */
    public function create(array $data): Employee
    {
        $role = $data['role'] ?? UserRole::Employee;

        Gate::authorize('create', Employee::class);
        Gate::authorize('assignRole', [Employee::class, $role]);

        $employee = DB::transaction(function () use ($data, $role): Employee {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'password' => Str::password(32),
                'role' => $role,
                'is_active' => true,
            ]);

            $employee = $user->employee()->create([
                'employee_number' => $data['employee_number'],
                'division_id' => $data['division_id'],
                'position' => $data['position'],
                'joined_at' => $data['joined_at'],
            ]);

            $this->activityLogger->log('employee.created', $employee, [], $this->snapshot($employee));

            return $employee;
        });

        Password::broker()->sendResetLink(['email' => $employee->user->email]);

        return $employee;
    }

    /**
     * Apply the given fields and log only what actually changed.
     *
     * @param  array{name?: string, email?: string, role?: UserRole, employee_number?: string, division_id?: int, position?: string, joined_at?: string}  $data
     */
    public function update(Employee $employee, array $data): Employee
    {
        Gate::authorize('update', $employee);

        $user = $employee->user;

        if (isset($data['role']) && $data['role'] !== $user->role) {
            Gate::authorize('assignRole', [Employee::class, $user->role]);
            Gate::authorize('assignRole', [Employee::class, $data['role']]);
        }

        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }

        return DB::transaction(function () use ($employee, $user, $data): Employee {
            $before = $this->snapshot($employee);

            $user->fill(array_intersect_key($data, array_flip(self::USER_FIELDS)))->save();
            $employee->fill(array_intersect_key($data, array_flip(self::EMPLOYEE_FIELDS)))->save();

            $after = $this->snapshot($employee->refresh());
            $changedKeys = array_keys(array_diff_assoc($after, $before));

            if ($changedKeys !== []) {
                $this->activityLogger->log(
                    'employee.updated',
                    $employee,
                    array_intersect_key($before, array_flip($changedKeys)),
                    array_intersect_key($after, array_flip($changedKeys)),
                );
            }

            return $employee;
        });
    }

    /**
     * End employment on the given date and block the login. History is kept.
     */
    public function deactivate(Employee $employee, CarbonImmutable $leftAt): void
    {
        Gate::authorize('deactivate', $employee);

        DB::transaction(function () use ($employee, $leftAt): void {
            $before = $this->snapshot($employee);

            $employee->update(['left_at' => $leftAt->toDateString()]);
            $employee->user->update(['is_active' => false]);

            $this->activityLogger->log(
                'employee.deactivated',
                $employee,
                ['left_at' => $before['left_at'], 'is_active' => true],
                ['left_at' => $leftAt->toDateString(), 'is_active' => false],
            );
        });
    }

    /**
     * Give the employee a specific shift on one date, or a day off when the shift is null.
     */
    public function setScheduleOverride(Employee $employee, CarbonImmutable $date, ?int $shiftId): ScheduleOverride
    {
        Gate::authorize('update', $employee);

        $override = $employee->scheduleOverrides()->whereDate('date', $date->toDateString())->first()
            ?? new ScheduleOverride(['employee_id' => $employee->id, 'date' => $date->toDateString()]);

        $previousShiftId = $override->exists ? $override->shift_id : false;
        $override->shift_id = $shiftId;
        $override->save();

        $this->activityLogger->log(
            'employee.schedule_set',
            $employee,
            $previousShiftId === false ? [] : ['date' => $date->toDateString(), 'shift_id' => $previousShiftId],
            ['date' => $date->toDateString(), 'shift_id' => $shiftId],
        );

        return $override;
    }

    public function removeScheduleOverride(ScheduleOverride $override): void
    {
        $employee = $override->employee;

        Gate::authorize('update', $employee);

        $override->delete();

        $this->activityLogger->log(
            'employee.schedule_removed',
            $employee,
            ['date' => $override->date->toDateString(), 'shift_id' => $override->shift_id],
        );
    }

    /**
     * @return array<string, int|string|null>
     */
    private function snapshot(Employee $employee): array
    {
        $user = $employee->user;

        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'employee_number' => $employee->employee_number,
            'division_id' => $employee->division_id,
            'position' => $employee->position,
            'joined_at' => $employee->joined_at->toDateString(),
            'left_at' => $employee->left_at?->toDateString(),
        ];
    }
}
