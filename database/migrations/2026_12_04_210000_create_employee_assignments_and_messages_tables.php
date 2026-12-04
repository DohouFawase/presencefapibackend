<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assigned_tasks', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'completed_at']);
        });

        Schema::create('employee_messages', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('sent_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->string('subject', 180);
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_messages');
        Schema::dropIfExists('assigned_tasks');
    }
};
