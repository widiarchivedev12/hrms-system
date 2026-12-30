<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Division;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->division = Division::factory()->create();
    }

    public function test_hr_creates_employee_with_login_account(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        $employee = $this->service()->create($this->employeeData());

        $user = $employee->user;
        $this->assertSame('Sari Wulandari', $user->name);
        $this->assertSame('sari@example.com', $user->email);
        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame('007', $employee->employee_number);
        $this->assertSame($this->division->id, $employee->division_id);
        $this->assertSame('2027-01-04', $employee->joined_at->toDateString());
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_failed_creation_leaves_no_orphan_user(): void
    {
        $this->actingAs(User::factory()->hr()->create());
        Employee::factory()->create(['employee_number' => '007']);
        $usersBefore = User::query()->count();

        try {
            $this->service()->create($this->employeeData());
            $this->fail('A duplicate employee number must be refused.');
        } catch (UniqueConstraintViolationException) {
            // expected
        }

        $this->assertSame($usersBefore, User::query()->count());
        Notification::assertNothingSent();
    }

    public function test_hr_cannot_grant_hr_role(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        $this->expectException(AuthorizationException::class);

        $this->service()->create($this->employeeData(['role' => UserRole::Hr]));
    }

    public function test_hr_cannot_revoke_hr_role(): void
    {
        $this->actingAs(User::factory()->hr()->create());
        $otherHr = Employee::factory()->for(User::factory()->hr())->create();

        try {
            $this->service()->update($otherHr, ['role' => UserRole::Employee]);
            $this->fail('HR must not be able to revoke the HR role.');
        } catch (AuthorizationException) {
            // expected
        }

        $this->assertSame(UserRole::Hr, $otherHr->user->fresh()->role);
    }

    public function test_owner_can_grant_hr_role(): void
    {
        $this->actingAs(User::factory()->owner()->create());

        $employee = $this->service()->create($this->employeeData(['role' => UserRole::Hr]));

        $this->assertSame(UserRole::Hr, $employee->user->role);
    }

    public function test_owner_can_promote_existing_employee_to_hr(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $employee = Employee::factory()->create();

        $this->service()->update($employee, ['role' => UserRole::Hr]);

        $this->assertSame(UserRole::Hr, $employee->user->fresh()->role);
    }

    public function test_deactivated_employee_keeps_history_and_cannot_log_in(): void
    {
        $this->actingAs(User::factory()->hr()->create());
        $employee = Employee::factory()->create();

        $this->service()->deactivate($employee, CarbonImmutable::parse('2027-01-31'));

        $employee->refresh();
        $this->assertSame('2027-01-31', $employee->left_at->toDateString());
        $this->assertFalse($employee->user->is_active);

        auth()->logout();
        $this->post(route('login.store'), ['email' => $employee->user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_hr_cannot_deactivate_another_hr(): void
    {
        $this->actingAs(User::factory()->hr()->create());
        $otherHr = Employee::factory()->for(User::factory()->hr())->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->deactivate($otherHr, CarbonImmutable::parse('2027-01-31'));
    }

    public function test_employee_changes_are_logged(): void
    {
        $hr = User::factory()->hr()->create();
        $this->actingAs($hr);
        $employee = Employee::factory()->create(['position' => 'Staf Gudang']);

        $this->service()->update($employee, ['position' => 'Kepala Gudang', 'name' => $employee->user->name]);

        $log = ActivityLog::query()->where('action', 'employee.updated')->sole();
        $this->assertSame($hr->id, $log->user_id);
        $this->assertTrue($log->subject->is($employee));
        $this->assertSame(['position' => 'Staf Gudang'], $log->old_values);
        $this->assertSame(['position' => 'Kepala Gudang'], $log->new_values);
    }

    public function test_update_without_changes_is_not_logged(): void
    {
        $this->actingAs(User::factory()->hr()->create());
        $employee = Employee::factory()->create(['position' => 'Staf Gudang']);

        $this->service()->update($employee, ['position' => 'Staf Gudang']);

        $this->assertSame(0, ActivityLog::query()->where('action', 'employee.updated')->count());
    }

    public function test_creation_and_deactivation_are_logged(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        $employee = $this->service()->create($this->employeeData());
        $this->service()->deactivate($employee, CarbonImmutable::parse('2027-02-28'));

        $this->assertSame(
            ['employee.created', 'employee.deactivated'],
            ActivityLog::query()->whereMorphedTo('subject', $employee)->orderBy('id')->pluck('action')->all(),
        );
    }

    private function service(): EmployeeService
    {
        return app(EmployeeService::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function employeeData(array $overrides = []): array
    {
        return [
            'name' => 'Sari Wulandari',
            'email' => 'sari@example.com',
            'employee_number' => '007',
            'division_id' => $this->division->id,
            'position' => 'Desainer',
            'joined_at' => '2027-01-04',
            'role' => UserRole::Employee,
            ...$overrides,
        ];
    }
}
