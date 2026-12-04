<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('absence_alerts', function (Blueprint $table) {
            $table->uuid()->primary();
            $table->foreignUuid('user_id')->references('uuid')->on('users')->cascadeOnDelete();
            $table->foreignUuid('work_schedule_id')->references('uuid')->on('work_schedules')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->timestamp('notified_at');
            $table->timestamps();

            $table->unique(['work_schedule_id', 'attendance_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('absence_alerts');
    }
};
