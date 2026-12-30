<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Division;
use App\Models\Employee;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_cannot_open_employee_pages(): void
    {
        $employee = Employee::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.employees.index'))->assertForbidden();
        $this->get(route('admin.employees.create'))->assertForbidden();
        $this->get(route('admin.employees.edit', $employee))->assertForbidden();
        $this->get(route('admin.employees.schedule', $employee))->assertForbidden();
    }

    public function test_hr_can_open_employee_pages(): void
    {
        $employee = Employee::factory()->create();
        $this->actingAs(User::factory()->hr()->create());

        $this->get(route('admin.employees.index'))->assertOk()->assertSee($employee->user->name);
        $this->get(route('admin.employees.create'))->assertOk();
        $this->get(route('admin.employees.edit', $employee))->assertOk();
        $this->get(route('admin.employees.schedule', $employee))->assertOk();
    }

    public function test_list_filters_by_name_division_and_status(): void
    {
        $creative = Division::factory()->create(['name' => 'Creative']);
        $warehouse = Division::factory()->create(['name' => 'Warehouse']);
        $sari = Employee::factory()->for($creative)->for(User::factory()->state(['name' => 'Sari']))->create();
        $budi = Employee::factory()->for($warehouse)->for(User::factory()->state(['name' => 'Budi']))->create();
        $agus = Employee::factory()->for($warehouse)->for(User::factory()->inactive()->state(['name' => 'Agus']))->create(['left_at' => '2027-01-31']);
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.employees.index')
            ->assertSee('Sari')->assertSee('Budi')->assertDontSee('Agus')
            ->set('search', 'sar')
            ->assertSee('Sari')->assertDontSee('Budi')
            ->set('search', '')
            ->set('divisionId', (string) $warehouse->id)
            ->assertSee('Budi')->assertDontSee('Sari')
            ->set('status', 'inactive')
            ->assertSee('Agus')->assertDontSee('Budi');
    }

    public function test_hr_creates_employee_from_form(): void
    {
        Notification::fake();
        $division = Division::factory()->create();
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.employees.form')
            ->set('name', 'Sari Wulandari')
            ->set('email', 'Sari@Example.com')
            ->set('employeeNumber', '007')
            ->set('divisionId', (string) $division->id)
            ->set('position', 'Desainer')
            ->set('joinedAt', '2027-01-04')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.employees.index'));

        $employee = Employee::query()->where('employee_number', '007')->sole();
        $this->assertSame('sari@example.com', $employee->user->email);
        $this->assertSame(UserRole::Employee, $employee->user->role);
    }

    public function test_form_rejects_duplicate_email_and_employee_number(): void
    {
        $existing = Employee::factory()->create(['employee_number' => '007']);
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.employees.form')
            ->set('name', 'Orang Lain')
            ->set('email', $existing->user->email)
            ->set('employeeNumber', '007')
            ->set('divisionId', (string) $existing->division_id)
            ->set('position', 'Staf')
            ->set('joinedAt', '2027-01-04')
            ->call('save')
            ->assertHasErrors(['email' => 'unique', 'employeeNumber' => 'unique']);
    }

    public function test_hr_form_does_not_offer_hr_role(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.employees.form')
            ->assertSet('canAssignHrRole', false)
            ->set('name', 'Sari')
            ->set('email', 'sari@example.com')
            ->set('employeeNumber', '007')
            ->set('divisionId', (string) Division::factory()->create()->id)
            ->set('position', 'Staf')
            ->set('joinedAt', '2027-01-04')
            ->set('role', 'hr')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'sari@example.com']);
    }

    public function test_hr_deactivates_employee_from_form(): void
    {
        $employee = Employee::factory()->create();
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.employees.form', ['employee' => $employee])
            ->set('leftAt', '2027-01-31')
            ->call('deactivate')
            ->assertHasNoErrors();

        $this->assertFalse($employee->user->fresh()->is_active);
        $this->assertSame('2027-01-31', $employee->fresh()->left_at->toDateString());
    }

    public function test_hr_sets_and_removes_schedule_override(): void
    {
        $employee = Employee::factory()->create();
        $nightShift = Shift::factory()->create(['starts_at' => '22:00', 'ends_at' => '06:00']);
        $this->actingAs(User::factory()->hr()->create());

        $page = Livewire::test('pages::admin.employees.schedule', ['employee' => $employee])
            ->set('date', '2027-01-09')
            ->set('shiftId', (string) $nightShift->id)
            ->call('save')
            ->assertHasNoErrors();

        $override = ScheduleOverride::query()->whereBelongsTo($employee)->sole();
        $this->assertSame($nightShift->id, $override->shift_id);

        $page->set('date', '2027-01-09')
            ->set('shiftId', '')
            ->call('save');

        $this->assertNull($override->fresh()->shift_id);

        $page->call('remove', $override->id);

        $this->assertModelMissing($override);
    }
}
