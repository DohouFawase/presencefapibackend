<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_compensations', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->decimal('monthly_amount', 14, 2);
            $table->char('currency', 3);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from', 'effective_until'], 'employee_compensation_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_compensations');
    }
};
