<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
    }

    public function test_deactivated_user_loses_active_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_new_user_defaults_to_active_employee(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_employee_cannot_open_hr_route(): void
    {
        $this->registerHrOnlyRoute();

        $this->actingAs(User::factory()->create())
            ->get('/_test/hr-only')
            ->assertForbidden();
    }

    public function test_hr_and_owner_can_open_hr_route(): void
    {
        $this->registerHrOnlyRoute();

        $this->actingAs(User::factory()->hr()->create())
            ->get('/_test/hr-only')
            ->assertOk();

        $this->actingAs(User::factory()->owner()->create())
            ->get('/_test/hr-only')
            ->assertOk();
    }

    public function test_has_role_matches_any_given_role(): void
    {
        $hr = User::factory()->hr()->make();

        $this->assertTrue($hr->hasRole(UserRole::Hr, UserRole::Owner));
        $this->assertFalse($hr->hasRole(UserRole::Owner));
    }

    public function test_create_owner_command_creates_active_owner(): void
    {
        $this->artisan('app:create-owner', ['name' => 'Pemilik Toko', 'email' => 'pemilik@example.com'])
            ->expectsQuestion('Kata sandi', 'kata-sandi-rahasia-123')
            ->assertSuccessful();

        $owner = User::query()->where('email', 'pemilik@example.com')->firstOrFail();

        $this->assertSame(UserRole::Owner, $owner->role);
        $this->assertTrue($owner->is_active);
        $this->assertTrue(Hash::check('kata-sandi-rahasia-123', $owner->password));
    }

    public function test_create_owner_command_refuses_existing_email(): void
    {
        User::factory()->create(['email' => 'pemilik@example.com']);

        $this->artisan('app:create-owner', ['name' => 'Pemilik Toko', 'email' => 'pemilik@example.com'])
            ->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_activity_logger_records_actor_subject_and_values(): void
    {
        $hr = User::factory()->hr()->create();
        $subject = User::factory()->create(['name' => 'Lama']);
        $this->actingAs($hr);

        app(ActivityLogger::class)->log('user.updated', $subject, ['name' => 'Lama'], ['name' => 'Baru']);

        $log = ActivityLog::query()->sole();
        $this->assertSame($hr->id, $log->user_id);
        $this->assertSame('user.updated', $log->action);
        $this->assertTrue($log->subject->is($subject));
        $this->assertSame(['name' => 'Lama'], $log->old_values);
        $this->assertSame(['name' => 'Baru'], $log->new_values);
    }

    private function registerHrOnlyRoute(): void
    {
        Route::middleware(['web', 'auth', 'active', 'role:hr,owner'])
            ->get('/_test/hr-only', fn (): string => 'ok');
    }
}
