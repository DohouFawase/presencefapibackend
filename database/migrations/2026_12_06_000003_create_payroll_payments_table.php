<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_payments', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->char('period', 7);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            $table->date('scheduled_on');
            $table->date('expected_on')->nullable();
            $table->string('status', 20)->default('scheduled')->index();
            $table->text('employee_message')->nullable();
            $table->text('internal_reason')->nullable();
            $table->timestamp('delay_notified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'period']);
            $table->index(['period', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
    }
};
