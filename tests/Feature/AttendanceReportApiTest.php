<?php

namespace Tests\Feature;

use App\Models\AbsenceAlert;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_get_filtered_employee_hours_and_lateness_report(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create([
            'role' => 'employee',
            'name' => 'Awa',
            'last_name' => 'Mensah',
        ]);
        $workSite = WorkSite::create([
            'name' => 'Site A',
            'latitude' => 6.37,
            'longitude' => 2.42,
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        $schedule = WorkSchedule::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $workSite->uuid,
            'weekday' => 4,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);
        Attendance::create([
            'user_id' => $employee->uuid,
            'work_site_id' => $workSite->uuid,
            'work_schedule_id' => $schedule->uuid,
            'attendance_date' => '2026-12-03',
            'checked_in_at' => Carbon::parse('2026-12-03 09:30:00', 'UTC'),
            'check_in_latitude' => 6.37,
            'check_in_longitude' => 2.42,
            'check_in_distance_meters' => 5,
            'checked_out_at' => Carbon::parse('2026-12-03 17:00:00', 'UTC'),
            'check_out_latitude' => 6.37,
            'check_out_longitude' => 2.42,
            'check_out_distance_meters' => 5,
        ]);
        LeaveRequest::create([
            'user_id' => $employee->uuid,
            'type' => 'paid_leave',
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-03',
            'status' => 'approved',
        ]);
        $absentEmployee = User::factory()->create([
            'role' => 'employee',
            'name' => 'Binta',
        ]);
        $absentSchedule = WorkSchedule::create([
            'user_id' => $absentEmployee->uuid,
            'work_site_id' => $workSite->uuid,
            'weekday' => 4,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);
        AbsenceAlert::create([
            'user_id' => $absentEmployee->uuid,
            'work_schedule_id' => $absentSchedule->uuid,
            'attendance_date' => '2026-12-03',
            'notified_at' => Carbon::parse('2026-12-03 09:15:00', 'UTC'),
        ]);

        $this->actingAs($administrator, 'api')
            ->getJson('/api/v1/admin/reports/attendance?from=2026-12-01&to=2026-12-31&work_site_id='.$workSite->uuid)
            ->assertOk()
            ->assertJsonPath('data.summary.attendance_count', 1)
            ->assertJsonPath('data.summary.worked_minutes', 450)
            ->assertJsonPath('data.summary.late_arrivals', 1)
            ->assertJsonPath('data.summary.late_minutes', 30)
            ->assertJsonPath('data.summary.absence_alerts', 1)
            ->assertJsonPath('data.summary.approved_leave_requests', 1)
            ->assertJsonPath('data.employees.0.employee_uuid', $employee->uuid)
            ->assertJsonPath('data.employees.0.sites.0', 'Site A');
    }

    public function test_report_requires_valid_date_range_and_admin_access(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/admin/reports/attendance?from=2026-12-01&to=2026-12-31')
            ->assertForbidden();

        $this->actingAs($administrator, 'api')
            ->getJson('/api/v1/admin/reports/attendance?from=2026-12-31&to=2026-12-01')
            ->assertUnprocessable();
    }
}
