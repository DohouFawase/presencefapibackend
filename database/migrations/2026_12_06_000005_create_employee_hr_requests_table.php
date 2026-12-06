<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_hr_requests', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->string('type', 30)->index();
            $table->text('reason');
            $table->date('requested_effective_date')->nullable();
            $table->decimal('requested_monthly_amount', 14, 2)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->text('review_response')->nullable();
            $table->decimal('approved_monthly_amount', 14, 2)->nullable();
            $table->date('approved_effective_date')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_hr_requests');
    }
};
