<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Division;
use App\Models\DivisionSchedule;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Monday 2027-01-04, shift 08:00-17:00, office at (-6.2, 106.8) with a 100 m radius.
 */
class ClockPageTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2027-01-04 07:55', 'Asia/Jakarta'));

        $shift = Shift::factory()->create(['starts_at' => '08:00', 'ends_at' => '17:00']);
        $division = Division::factory()->create();

        foreach (range(1, 5) as $weekday) {
            DivisionSchedule::factory()->create(['division_id' => $division->id, 'weekday' => $weekday, 'shift_id' => $shift->id]);
        }

        $this->employee = Employee::factory()
            ->for($division)
            ->for(User::factory()->state(['privacy_accepted_at' => '2026-12-01 09:00']))
            ->create();

        WorkLocation::factory()->create(['latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
    }

    public function test_employee_sees_clock_in_button(): void
    {
        $this->actingAs($this->employee->user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Absen masuk');
    }

    public function test_employee_must_accept_privacy_notice_before_first_clock_in(): void
    {
        $this->employee->user->update(['privacy_accepted_at' => null]);
        $this->actingAs($this->employee->user);

        $page = $this->clockPage()->call('clock');

        $page->assertSet('showPrivacyNotice', true);
        $this->assertSame(0, Attendance::query()->count());

        $page->call('acceptPrivacy')->call('clock');

        $this->assertNotNull($this->employee->user->fresh()->privacy_accepted_at);
        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_employee_can_clock_in_with_selfie_and_location(): void
    {
        $this->actingAs($this->employee->user);

        $this->clockPage()->call('clock')->assertHasNoErrors();

        $attendance = Attendance::query()->sole();
        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        Storage::disk('local')->assertExists($attendance->clock_in_selfie_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_employee_clocks_out_with_the_same_button(): void
    {
        $this->actingAs($this->employee->user);
        $this->clockPage()->call('clock');

        $this->travelTo(CarbonImmutable::parse('2027-01-04 17:05', 'Asia/Jakarta'));
        $this->clockPage()->assertSee('Absen pulang')->call('clock');

        $attendance = Attendance::query()->sole();
        $this->assertSame('2027-01-04 17:05:00', $attendance->clock_out_at->toDateTimeString());
        Storage::disk('local')->assertExists($attendance->clock_out_selfie_path);
    }

    public function test_late_second_tap_of_clock_in_does_not_clock_out(): void
    {
        $this->actingAs($this->employee->user);
        $page = $this->clockPage();
        $staleTap = $this->clockPage();

        $page->call('clock');
        $staleTap->call('clock');

        $attendance = Attendance::query()->sole();
        $this->assertSame('2027-01-04 07:55:00', $attendance->clock_in_at->toDateTimeString());
        $this->assertNull($attendance->clock_out_at);
        $this->assertCount(1, Storage::disk('local')->allFiles('selfies'));
    }

    public function test_selfie_must_be_an_image_of_at_most_2_mb(): void
    {
        $this->actingAs($this->employee->user);

        $this->clockPage(UploadedFile::fake()->create('selfie.pdf', 100, 'application/pdf'))
            ->call('clock')
            ->assertHasErrors(['selfie']);

        $this->clockPage(UploadedFile::fake()->image('selfie.jpg')->size(2049))
            ->call('clock')
            ->assertHasErrors(['selfie']);

        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_client_supplied_time_is_ignored(): void
    {
        $this->actingAs($this->employee->user);

        $this->clockPage()->call('clock', '2027-01-04 06:00:00');

        $this->assertSame('2027-01-04 07:55:00', Attendance::query()->sole()->clock_in_at->toDateTimeString());
    }

    public function test_outside_area_asks_for_a_reason_then_needs_review(): void
    {
        $this->actingAs($this->employee->user);

        $page = $this->clockPage()
            ->set('latitude', -6.21)
            ->call('clock')
            ->assertSet('needsReason', true);

        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('selfies'));

        $page->set('reason', 'Kunjungan ke supplier')->call('clock');

        $this->assertSame(AttendanceStatus::NeedsReview, Attendance::query()->sole()->status);
    }

    public function test_employee_can_view_own_selfie(): void
    {
        $attendance = $this->attendanceWithSelfie($this->employee);

        $this->actingAs($this->employee->user)
            ->get(route('attendance.selfie', [$attendance, 'in']))
            ->assertOk();
    }

    public function test_employee_cannot_view_another_employees_selfie(): void
    {
        $attendance = $this->attendanceWithSelfie(Employee::factory()->create());

        $this->actingAs($this->employee->user)
            ->get(route('attendance.selfie', [$attendance, 'in']))
            ->assertForbidden();
    }

    public function test_hr_can_view_selfie(): void
    {
        $attendance = $this->attendanceWithSelfie($this->employee);

        $this->actingAs(User::factory()->hr()->create())
            ->get(route('attendance.selfie', [$attendance, 'in']))
            ->assertOk();
    }

    public function test_guest_cannot_view_selfie(): void
    {
        $attendance = $this->attendanceWithSelfie($this->employee);

        $this->get(route('attendance.selfie', [$attendance, 'in']))->assertRedirect(route('login'));
    }

    public function test_owner_without_employee_record_sees_dashboard_not_clock_button(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Absen masuk');
    }

    public function test_user_without_employee_record_cannot_clock_in(): void
    {
        $this->actingAs(User::factory()->owner()->create());

        $this->clockPage()->call('clock')->assertForbidden();

        $this->assertSame(0, Attendance::query()->count());
    }

    /**
     * Livewire's fake temporary uploads lose their metadata when created during time travel,
     * so the selfie is uploaded at the real time and the test time is restored afterwards.
     */
    private function clockPage(?UploadedFile $selfie = null): Testable
    {
        $page = Livewire::test('pages::employee.home')
            ->set('latitude', -6.2)
            ->set('longitude', 106.8);

        $testNow = now();
        $this->travelBack();
        $page->set('selfie', $selfie ?? UploadedFile::fake()->image('selfie.jpg', 720, 960));
        $this->travelTo($testNow);

        return $page;
    }

    private function attendanceWithSelfie(Employee $employee): Attendance
    {
        Storage::disk('local')->put("selfies/{$employee->id}/in.jpg", 'jpeg-bytes');

        return Attendance::factory()->for($employee)->create([
            'clock_in_selfie_path' => "selfies/{$employee->id}/in.jpg",
        ]);
    }
}
