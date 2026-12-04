<?php

namespace Tests\Feature;

use App\Mail\EmployeeAttendanceBadgeMail;
use App\Models\Attendance;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminEmployeeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_create_an_employee_with_a_server_generated_password(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $administrator = User::factory()->create(['role' => 'admin']);
        $this->assertTrue($administrator->is_active);

        $response = $this->actingAs($administrator, 'api')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Aminata',
                'last_name' => 'Mensah',
                'email' => 'aminata@example.com',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Aminata')
            ->assertJsonPath('data.last_name', 'Mensah')
            ->assertJsonPath('data.email', 'aminata@example.com')
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonMissingPath('data.password')
            ->assertJsonPath('message', 'Le compte, la carte QR et le mot de passe initial ont été envoyés par e-mail.');

        $employee = User::findOrFail($response->json('data.uuid'));
        $badgeToken = $response->json('badge_qr_payload');

        $this->assertSame('employee', $employee->role);
        $this->assertNotEmpty($employee->password);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $badgeToken);
        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'email' => 'aminata@example.com',
            'role' => 'employee',
        ]);

        Mail::assertSent(EmployeeAttendanceBadgeMail::class, ['aminata@example.com']);
        $mail = Mail::sent(EmployeeAttendanceBadgeMail::class)->first();
        $this->assertNotEmpty($mail->initialPassword);
        $this->assertTrue(Hash::check($mail->initialPassword, $employee->password));
        $emailHtml = $mail->render();
        $this->assertStringContainsString($mail->initialPassword, $emailHtml);
        $this->assertStringContainsString('src="data:image/png;base64,', $emailHtml);

        $this->postJson('/api/login', [
            'email' => 'aminata@example.com',
            'password' => $mail->initialPassword,
        ])->assertOk()
            ->assertJsonPath('user.role', 'employee');
    }

    public function test_employee_creation_fails_without_a_mail_delivery_transport(): void
    {
        Mail::fake();
        config(['mail.default' => 'log']);
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($administrator, 'api')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Aminata',
                'last_name' => 'Mensah',
                'email' => 'aminata@example.com',
            ])
            ->assertServiceUnavailable();

        $this->assertDatabaseMissing('users', ['email' => 'aminata@example.com']);
        Mail::assertNothingSent();
    }

    public function test_administrator_can_list_employees_without_list_administrators(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($administrator, 'api')
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $employee->uuid)
            ->assertJsonPath('data.0.role', 'employee');
    }

    public function test_administrator_can_load_an_employee_for_editing(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create([
            'role' => 'employee',
            'name' => 'Aminata',
            'last_name' => 'Mensah',
        ]);

        $this->actingAs($administrator, 'api')
            ->getJson("/api/v1/admin/users/{$employee->uuid}")
            ->assertOk()
            ->assertJsonPath('data.uuid', $employee->uuid)
            ->assertJsonPath('data.name', 'Aminata')
            ->assertJsonPath('data.last_name', 'Mensah')
            ->assertJsonPath('data.email', $employee->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_administrator_cannot_load_another_administrator_as_an_employee(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $otherAdministrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($administrator, 'api')
            ->getJson("/api/v1/admin/users/{$otherAdministrator->uuid}")
            ->assertNotFound();
    }

    public function test_employee_cannot_create_another_employee_or_set_a_role(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($employee, 'api')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Aminata',
                'last_name' => 'Mensah',
                'email' => 'aminata@example.com',
            ])
            ->assertForbidden();

        $administrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($administrator, 'api')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Aminata',
                'last_name' => 'Mensah',
                'email' => 'aminata@example.com',
                'role' => 'admin',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'aminata@example.com']);
    }

    public function test_public_registration_is_not_available(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Aminata',
            'last_name' => 'Mensah',
            'email' => 'aminata@example.com',
            'password' => 'Password-Long-123',
        ])->assertNotFound();
    }

    public function test_administrator_can_update_employee_profile(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create([
            'role' => 'employee',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($administrator, 'api')
            ->patchJson("/api/v1/admin/users/{$employee->uuid}", [
                'name' => 'Aminata',
                'email' => 'aminata.updated@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Aminata')
            ->assertJsonPath('data.email', 'aminata.updated@example.com')
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.is_active', true);
    }

    public function test_administrator_can_deactivate_and_reactivate_employee_without_deleting_history(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        [$employee, $workSite, $attendance] = $this->createEmployeeWithClosedAttendance();
        $badgeToken = bin2hex(random_bytes(32));
        $kioskToken = bin2hex(random_bytes(32));
        $employee->forceFill([
            'attendance_badge_token_hash' => hash('sha256', $badgeToken),
        ])->save();
        $workSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $kioskToken),
        ])->save();

        $this->actingAs($administrator, 'api')
            ->deleteJson("/api/v1/admin/users/{$employee->uuid}")
            ->assertOk()
            ->assertJsonPath('message', 'Employé désactivé; son historique est conservé.');

        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'is_active' => false,
            'attendance_badge_token_hash' => null,
        ]);
        $this->assertDatabaseHas('attendances', ['uuid' => $attendance->uuid]);

        $this->postJson('/api/v1/attendance/qr/check-in', [
            'badge_token' => $badgeToken,
            'kiosk_token' => $kioskToken,
        ])->assertUnauthorized();

        $this->patchJson("/api/v1/admin/users/{$employee->uuid}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_employee_with_open_attendance_cannot_be_deactivated(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        [$employee] = $this->createEmployeeWithClosedAttendance(checkedOut: false);

        $this->actingAs($administrator, 'api')
            ->deleteJson("/api/v1/admin/users/{$employee->uuid}")
            ->assertConflict();

        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'is_active' => true,
        ]);
    }

    public function test_deactivated_employee_cannot_log_in_or_use_authenticated_routes(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'email' => 'inactive@example.com',
        ]);
        $employee->forceFill(['is_active' => false])->save();

        $this->postJson('/api/login', [
            'email' => 'inactive@example.com',
            'password' => 'password',
        ])->assertUnauthorized();

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/attendance')
            ->assertForbidden();
    }

    private function createEmployeeWithClosedAttendance(bool $checkedOut = true): array
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $workSite = WorkSite::create([
            'name' => 'Site de test',
            'latitude' => 6.37,
            'longitude' => 2.42,
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        $schedule = WorkSchedule::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $workSite->uuid,
            'weekday' => now()->isoWeekday(),
            'start_time' => '08:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
        $attendance = Attendance::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $workSite->uuid,
            'work_schedule_id' => $schedule->uuid,
            'attendance_date' => today()->toDateString(),
            'checked_in_at' => now(),
            'check_in_latitude' => 6.37,
            'check_in_longitude' => 2.42,
            'check_in_distance_meters' => 0,
            'checked_out_at' => $checkedOut ? now() : null,
            'check_out_latitude' => $checkedOut ? 6.37 : null,
            'check_out_longitude' => $checkedOut ? 2.42 : null,
            'check_out_distance_meters' => $checkedOut ? 0 : null,
        ]);

        return [$employee, $workSite, $attendance];
    }
}
