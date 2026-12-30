<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\DivisionSchedule;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function masterDataRoutes(): array
    {
        return [
            'divisions' => ['admin.settings.divisions'],
            'locations' => ['admin.settings.locations'],
            'shifts' => ['admin.settings.shifts'],
            'holidays' => ['admin.settings.holidays'],
        ];
    }

    #[DataProvider('masterDataRoutes')]
    public function test_hr_can_open_master_data_pages(string $routeName): void
    {
        $this->actingAs(User::factory()->hr()->create())
            ->get(route($routeName))
            ->assertOk();
    }

    #[DataProvider('masterDataRoutes')]
    public function test_employee_cannot_open_master_data_pages(string $routeName): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route($routeName))
            ->assertForbidden();
    }

    public function test_employee_cannot_call_master_data_actions_directly(): void
    {
        $shift = Shift::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::admin.settings.shifts')->assertForbidden();

        $this->assertModelExists($shift);
    }

    public function test_hr_can_create_division(): void
    {
        $shift = Shift::factory()->create();
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.divisions')
            ->call('create')
            ->set('name', 'Creative')
            ->set('weekdays.1', (string) $shift->id)
            ->set('weekdays.6', '')
            ->call('save')
            ->assertHasNoErrors();

        $division = Division::query()->where('name', 'Creative')->sole();
        $this->assertTrue($division->is_active);
        $this->assertSame(
            [1 => $shift->id],
            DivisionSchedule::query()->where('division_id', $division->id)->pluck('shift_id', 'weekday')->all(),
        );
    }

    public function test_editing_division_replaces_its_weekly_schedule(): void
    {
        $shift = Shift::factory()->create();
        $division = Division::factory()->create();
        DivisionSchedule::factory()->create(['division_id' => $division->id, 'weekday' => 1, 'shift_id' => $shift->id]);
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.divisions')
            ->call('edit', $division->id)
            ->assertSet('weekdays.1', (string) $shift->id)
            ->set('weekdays.1', '')
            ->set('weekdays.2', (string) $shift->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            [2 => $shift->id],
            DivisionSchedule::query()->where('division_id', $division->id)->pluck('shift_id', 'weekday')->all(),
        );
    }

    public function test_division_name_must_be_unique(): void
    {
        Division::factory()->create(['name' => 'Creative']);
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.divisions')
            ->call('create')
            ->set('name', 'Creative')
            ->call('save')
            ->assertHasErrors(['name' => 'unique']);
    }

    public function test_shift_in_use_cannot_be_deleted(): void
    {
        $shift = Shift::factory()->create();
        DivisionSchedule::factory()->create(['shift_id' => $shift->id]);
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.shifts')
            ->call('delete', $shift->id)
            ->assertSee('Shift masih dipakai di jadwal');

        $this->assertModelExists($shift);
    }

    public function test_unused_shift_can_be_deleted(): void
    {
        $shift = Shift::factory()->create();
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.shifts')
            ->call('delete', $shift->id);

        $this->assertModelMissing($shift);
    }

    public function test_hr_can_create_overnight_shift(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.shifts')
            ->call('create')
            ->set('name', 'Malam')
            ->set('startsAt', '22:00')
            ->set('endsAt', '06:00')
            ->set('lateToleranceMinutes', 10)
            ->call('save')
            ->assertHasNoErrors();

        $shift = Shift::query()->where('name', 'Malam')->sole();
        $this->assertSame('22:00', $shift->starts_at);
        $this->assertSame('06:00', $shift->ends_at);
    }

    public function test_hr_can_create_work_location(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.locations')
            ->call('create')
            ->set('name', 'Kantor Pusat')
            ->set('latitude', '-6.2000000')
            ->set('longitude', '106.8166667')
            ->set('radiusM', 100)
            ->call('save')
            ->assertHasNoErrors();

        $location = WorkLocation::query()->where('name', 'Kantor Pusat')->sole();
        $this->assertEqualsWithDelta(-6.2, $location->latitude, 0.0000001);
        $this->assertSame(100, $location->radius_m);
        $this->assertTrue($location->is_active);
    }

    public function test_work_location_rejects_impossible_coordinates(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.locations')
            ->call('create')
            ->set('name', 'Salah')
            ->set('latitude', '91')
            ->set('longitude', '181')
            ->set('radiusM', 100)
            ->call('save')
            ->assertHasErrors(['latitude', 'longitude']);
    }

    public function test_hr_can_add_and_delete_holiday(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        Livewire::test('pages::admin.settings.holidays')
            ->set('date', '2027-01-01')
            ->set('description', 'Tahun Baru')
            ->call('save')
            ->assertHasNoErrors();

        $holiday = Holiday::query()->sole();
        $this->assertSame('2027-01-01', $holiday->date->toDateString());

        Livewire::test('pages::admin.settings.holidays')
            ->call('delete', $holiday->id);

        $this->assertModelMissing($holiday);
    }
}
