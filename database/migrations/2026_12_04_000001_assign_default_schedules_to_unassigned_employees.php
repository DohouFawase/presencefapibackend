<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $activeSiteIds = DB::table('work_sites')
            ->where('is_active', true)
            ->limit(2)
            ->pluck('uuid');

        if ($activeSiteIds->count() !== 1) {
            return;
        }

        $now = now();
        $employeesWithoutSchedules = DB::table('users as employees')
            ->where('employees.role', 'employee')
            ->where('employees.is_active', true)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('work_schedules')
                    ->whereColumn('work_schedules.user_id', 'employees.uuid');
            })
            ->pluck('employees.uuid');

        foreach ($employeesWithoutSchedules as $employeeId) {
            $schedules = [];

            foreach (range(1, 5) as $weekday) {
                $schedules[] = [
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $employeeId,
                    'work_site_id' => $activeSiteIds->first(),
                    'weekday' => $weekday,
                    'start_time' => '08:30:00',
                    'end_time' => '18:00:00',
                    'grace_period_minutes' => 15,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('work_schedules')->insert($schedules);
        }
    }

    public function down(): void
    {
        // Employee schedules may already be referenced by attendance records.
    }
};
