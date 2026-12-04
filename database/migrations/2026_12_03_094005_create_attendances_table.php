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
        Schema::create('attendances', function (Blueprint $table) {
            $table->uuid()->primary();
            $table->foreignUuid('user_id')->references('uuid')->on('users')->cascadeOnDelete();
            $table->foreignUuid('work_site_id')->references('uuid')->on('work_sites')->restrictOnDelete();
            $table->foreignUuid('work_schedule_id')->references('uuid')->on('work_schedules')->restrictOnDelete();
            $table->date('attendance_date');
            $table->timestamp('checked_in_at');
            $table->decimal('check_in_latitude', 10, 7);
            $table->decimal('check_in_longitude', 10, 7);
            $table->decimal('check_in_distance_meters', 10, 2);
            $table->timestamp('checked_out_at')->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->decimal('check_out_distance_meters', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['work_schedule_id', 'attendance_date']);
            $table->index(['user_id', 'attendance_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
