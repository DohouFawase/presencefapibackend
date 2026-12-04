<?php

namespace Tests\Feature;

use App\Mail\EmployeeAttendanceBadgeMail;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_employee_can_check_in_inside_the_work_site_radius(): void
    {
        [$employee, $workSite] = $this->createEmployeeWithSchedule();

        $response = $this->actingAs($employee, 'api')
            ->postJson('/api/v1/attendance/check-in', [
                'latitude' => $workSite->latitude,
                'longitude' => $workSite->longitude,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.work_site.uuid', $workSite->uuid)
            ->assertJsonPath('data.work_schedule.start_time', '09:00')
            ->assertJsonPath('data.check_in_location.latitude', $workSite->latitude);

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_attendance_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/attendance')->assertUnauthorized();
    }

    public function test_employee_can_check_in_and_out_with_badge_and_kiosk_tokens_without_login(): void
    {
        [$employee, $workSite] = $this->createEmployeeWithSchedule();
        $token = bin2hex(random_bytes(32));
        $kioskToken = bin2hex(random_bytes(32));
        $employee->forceFill([
            'attendance_badge_token_hash' => hash('sha256', $token),
        ])->save();
        $workSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $kioskToken),
        ])->save();

        $payload = [
            'badge_token' => $token,
            'kiosk_token' => $kioskToken,
        ];

        $this->postJson('/api/v1/attendance/qr/check-in', $payload)
            ->assertCreated()
            ->assertJsonPath('data.user_id', $employee->uuid)
            ->assertJsonPath('employee.name', $employee->name)
            ->assertJsonPath('employee.last_name', $employee->last_name);

        $this->postJson('/api/v1/attendance/qr/check-out', $payload)
            ->assertOk()
            ->assertJsonPath('data.user_id', $employee->uuid)
            ->assertJsonPath('employee.name', $employee->name)
            ->assertJsonPath('employee.last_name', $employee->last_name);

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_qr_badge_cannot_record_a_second_arrival_or_departure_on_the_same_day(): void
    {
        [$employee, $workSite] = $this->createEmployeeWithSchedule();
        $badgeToken = bin2hex(random_bytes(32));
        $kioskToken = bin2hex(random_bytes(32));
        $employee->forceFill([
            'attendance_badge_token_hash' => hash('sha256', $badgeToken),
        ])->save();
        $workSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $kioskToken),
        ])->save();

        $payload = [
            'badge_token' => $badgeToken,
            'kiosk_token' => $kioskToken,
        ];

        $this->postJson('/api/v1/attendance/qr/check-in', $payload)->assertCreated();
        $this->postJson('/api/v1/attendance/qr/check-in', $payload)
            ->assertConflict()
            ->assertJsonPath('message', 'Un pointage d’arrivée est déjà enregistré pour cette journée.');

        $this->postJson('/api/v1/attendance/qr/check-out', $payload)->assertOk();
        $this->postJson('/api/v1/attendance/qr/check-out', $payload)
            ->assertConflict()
            ->assertJsonPath('message', 'Le pointage de départ est déjà enregistré pour cette journée.');

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_employee_cannot_check_in_twice_on_the_same_day_at_different_work_sites(): void
    {
        [$employee, $firstSite] = $this->createEmployeeWithSchedule();
        $badgeToken = bin2hex(random_bytes(32));
        $firstKioskToken = bin2hex(random_bytes(32));
        $employee->forceFill([
            'attendance_badge_token_hash' => hash('sha256', $badgeToken),
        ])->save();
        $firstSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $firstKioskToken),
        ])->save();

        $secondSite = WorkSite::create([
            'name' => 'Deuxième site',
            'latitude' => $firstSite->latitude,
            'longitude' => $firstSite->longitude,
            'radius_meters' => 200,
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        WorkSchedule::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $secondSite->uuid,
            'weekday' => Carbon::now('UTC')->isoWeekday(),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);
        $secondKioskToken = bin2hex(random_bytes(32));
        $secondSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $secondKioskToken),
        ])->save();

        $this->postJson('/api/v1/attendance/qr/check-in', [
            'badge_token' => $badgeToken,
            'kiosk_token' => $firstKioskToken,
        ])->assertCreated();

        $this->postJson('/api/v1/attendance/qr/check-in', [
            'badge_token' => $badgeToken,
            'kiosk_token' => $secondKioskToken,
        ])->assertConflict();

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_invalid_qr_badge_cannot_record_attendance(): void
    {
        $this->createEmployeeWithSchedule();

        $this->postJson('/api/v1/attendance/qr/check-in', [
            'badge_token' => str_repeat('a', 64),
            'kiosk_token' => str_repeat('b', 64),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_administrator_can_issue_and_revoke_employee_qr_badges(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'employee']);

        $response = $this->actingAs($administrator, 'api')
            ->postJson("/api/v1/admin/users/{$employee->uuid}/attendance-badge")
            ->assertCreated();

        $token = $response->json('badge_qr_payload');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'attendance_badge_token_hash' => hash('sha256', $token),
        ]);
        Mail::assertSent(EmployeeAttendanceBadgeMail::class, 1);
        Mail::assertSent(EmployeeAttendanceBadgeMail::class, [$employee->email]);
        $mail = Mail::sent(EmployeeAttendanceBadgeMail::class)->first();
        $this->assertSame($employee->uuid, $mail->employee->uuid);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $mail->qrCodePng);
        $html = $mail->render();
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertStringContainsString($employee->name, $html);

        $this->deleteJson("/api/v1/admin/users/{$employee->uuid}/attendance-badge")
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'attendance_badge_token_hash' => null,
        ]);
    }

    public function test_badge_issuance_requires_a_mailer_that_delivers_email(): void
    {
        Mail::fake();
        config(['mail.default' => 'log']);
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($administrator, 'api')
            ->postJson("/api/v1/admin/users/{$employee->uuid}/attendance-badge")
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Configurez un serveur SMTP avant d’émettre et d’envoyer la carte QR.');

        $this->assertDatabaseHas('users', [
            'uuid' => $employee->uuid,
            'attendance_badge_token_hash' => null,
        ]);
        Mail::assertNothingSent();
    }

    public function test_administrator_can_issue_and_revoke_a_kiosk_key(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        [, $workSite] = $this->createEmployeeWithSchedule();

        $response = $this->actingAs($administrator, 'api')
            ->postJson("/api/v1/admin/work-sites/{$workSite->uuid}/attendance-kiosk")
            ->assertCreated();

        $token = $response->json('kiosk_token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertDatabaseHas('work_sites', [
            'uuid' => $workSite->uuid,
            'attendance_kiosk_token_hash' => hash('sha256', $token),
        ]);

        $this->deleteJson("/api/v1/admin/work-sites/{$workSite->uuid}/attendance-kiosk")
            ->assertOk();

        $this->assertDatabaseHas('work_sites', [
            'uuid' => $workSite->uuid,
            'attendance_kiosk_token_hash' => null,
        ]);
    }

    public function test_employee_cannot_check_in_outside_the_work_site_radius(): void
    {
        [$employee] = $this->createEmployeeWithSchedule();

        $this->actingAs($employee, 'api')
            ->postJson('/api/v1/attendance/check-in', [
                'latitude' => 6.4,
                'longitude' => 2.42,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'outside_work_site_geofence');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_employee_cannot_register_the_same_open_arrival_twice(): void
    {
        [$employee, $workSite] = $this->createEmployeeWithSchedule();
        $this->actingAs($employee, 'api');

        $payload = [
            'latitude' => $workSite->latitude,
            'longitude' => $workSite->longitude,
        ];

        $this->postJson('/api/v1/attendance/check-in', $payload)->assertCreated();
        $this->postJson('/api/v1/attendance/check-in', $payload)->assertConflict();
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_employee_cannot_access_administrator_routes(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/admin/work-sites')
            ->assertForbidden();
    }

    public function test_administrator_can_create_a_work_site(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($administrator, 'api')
            ->postJson('/api/v1/admin/work-sites', [
                'name' => 'Bureau principal',
                'latitude' => 6.37,
                'longitude' => 2.42,
                'timezone' => 'Africa/Porto-Novo',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Bureau principal');

        $this->assertDatabaseHas('work_sites', ['name' => 'Bureau principal']);
    }

    public function test_administrator_can_assign_a_work_schedule_to_an_employee(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'employee']);
        $workSite = WorkSite::create([
            'name' => 'Bureau principal',
            'latitude' => 6.37,
            'longitude' => 2.42,
            'timezone' => 'Africa/Porto-Novo',
        ]);

        $this->actingAs($administrator, 'api')
            ->postJson('/api/v1/admin/work-schedules', [
                'user_id' => $employee->uuid,
                'work_site_id' => $workSite->uuid,
                'weekday' => 4,
                'start_time' => '08:00',
                'end_time' => '16:00',
                'grace_period_minutes' => 15,
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.uuid', $employee->uuid)
            ->assertJsonPath('data.start_time', '08:00')
            ->assertJsonPath('data.work_site.uuid', $workSite->uuid);
    }

    public function test_overdue_absence_alert_is_sent_only_once(): void
    {
        [$employee, , $schedule] = $this->createEmployeeWithSchedule();
        $schedule->update(['start_time' => '09:45:00']);
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->artisan('attendance:notify-absences')->assertSuccessful();
        $this->artisan('attendance:notify-absences')->assertSuccessful();

        $this->assertDatabaseCount('absence_alerts', 1);
        $this->assertCount(1, $administrator->notifications);
        $this->assertSame($employee->uuid, $administrator->notifications->first()->data['employee_id']);

        $this->actingAs($administrator, 'api')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'employee_absence');

        $notificationId = $administrator->notifications->first()->id;
        $this->patchJson("/api/v1/notifications/{$notificationId}/read")->assertOk();
    }

    public function test_inactive_employee_does_not_trigger_absence_alerts(): void
    {
        [$employee, , $schedule] = $this->createEmployeeWithSchedule();
        $schedule->update(['start_time' => '09:45:00']);
        $employee->forceFill(['is_active' => false])->save();
        User::factory()->create(['role' => 'admin']);

        $this->artisan('attendance:notify-absences')->assertSuccessful();

        $this->assertDatabaseCount('absence_alerts', 0);
    }

    public function test_approved_leave_prevents_an_absence_alert(): void
    {
        [$employee, , $schedule] = $this->createEmployeeWithSchedule();
        $schedule->update(['start_time' => '09:00:00']);
        User::factory()->create(['role' => 'admin']);
        LeaveRequest::create([
            'user_id' => $employee->uuid,
            'type' => 'paid_leave',
            'start_date' => Carbon::now('UTC')->toDateString(),
            'end_date' => Carbon::now('UTC')->toDateString(),
            'status' => 'approved',
        ]);

        $this->artisan('attendance:notify-absences')->assertSuccessful();

        $this->assertDatabaseCount('absence_alerts', 0);
    }

    private function createEmployeeWithSchedule(): array
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $workSite = WorkSite::create([
            'name' => 'Bureau de test',
            'latitude' => 6.37,
            'longitude' => 2.42,
            'radius_meters' => 200,
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        $schedule = WorkSchedule::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $workSite->uuid,
            'weekday' => Carbon::now('UTC')->isoWeekday(),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);

        return [$employee, $workSite, $schedule];
    }
}
