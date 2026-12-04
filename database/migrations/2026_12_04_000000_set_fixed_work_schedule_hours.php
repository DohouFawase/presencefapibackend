<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('work_schedules')->update([
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
            'grace_period_minutes' => 15,
        ]);

        DB::table('work_schedules')
            ->where('weekday', '>', 5)
            ->update(['is_active' => false]);
    }

    public function down(): void
    {
        // The previous per-schedule values cannot be reconstructed.
    }
};
