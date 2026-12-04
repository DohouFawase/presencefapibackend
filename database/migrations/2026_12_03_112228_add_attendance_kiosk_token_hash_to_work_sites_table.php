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
        Schema::table('work_sites', function (Blueprint $table) {
            $table->string('attendance_kiosk_token_hash', 64)->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_sites', function (Blueprint $table) {
            $table->dropUnique(['attendance_kiosk_token_hash']);
            $table->dropColumn('attendance_kiosk_token_hash');
        });
    }
};
