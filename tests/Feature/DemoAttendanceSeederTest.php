<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use Database\Seeders\DemoAttendanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoAttendanceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_attendance_seeder_creates_and_updates_its_records_idempotently(): void
    {
        config([
            'attendance.seeding.admin_email' => 'admin@example.test',
            'attendance.seeding.admin_password' => 'a-strong-admin-password',
            'attendance.seeding.employee_email' => 'employee@example.test',
            'attendance.seeding.employee_password' => 'a-strong-employee-password',
            'attendance.seeding.site_name' => 'Dedokpo Cotonou',
            'attendance.seeding.site_latitude' => 6.368758,
            'attendance.seeding.site_longitude' => 2.439743,
        ]);

        $this->seed(DemoAttendanceSeeder::class);
        $this->seed(DemoAttendanceSeeder::class);

        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('work_sites', 1);
        $this->assertDatabaseCount('work_schedules', 25);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.test',
            'role' => 'admin',
        ]);

        $employee = User::query()->where('email', 'employee@example.test')->firstOrFail();
        $this->assertSame(5, $employee->workSchedules()->count());
        $this->assertSame(5, User::query()->where('role', 'employee')->count());
        $this->assertSame('Dedokpo Cotonou', WorkSite::query()->firstOrFail()->name);
        $this->assertSame(15, WorkSchedule::query()->firstOrFail()->grace_period_minutes);
    }
}
