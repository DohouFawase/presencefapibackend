<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_schedule_templates', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->foreignUuid('work_site_id')->constrained('work_sites', 'uuid')->restrictOnDelete();
            $table->json('weekdays');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('grace_period_minutes')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_templates');
    }
};
