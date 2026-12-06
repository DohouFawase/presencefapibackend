<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_payments', function (Blueprint $table): void {
            $table->string('approval_status', 20)->default('pending')->after('status')->index();
            $table->foreignUuid('approved_by')->nullable()->after('created_by')->references('uuid')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_payments', function (Blueprint $table): void {
            $table->dropForeign(['approved_by']);
            $table->dropColumn(['approval_status', 'approved_by', 'approved_at']);
        });
    }
};
