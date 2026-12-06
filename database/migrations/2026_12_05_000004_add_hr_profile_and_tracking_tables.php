<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('job_title')->nullable()->after('last_name');
            $table->date('hired_at')->nullable()->after('birth_date');
        });

        Schema::create('employee_lifecycle_tasks', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->foreignUuid('employee_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->string('phase', 20)->index();
            $table->string('title');
            $table->timestamp('completed_at')->nullable();
            $table->foreignUuid('completed_by')->nullable()->references('uuid')->on('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->references('uuid')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'phase']);
        });

        $defaults = [
            'onboarding' => ['Signer les documents d’embauche', 'Créer les accès professionnels', 'Présenter les règles et procédures', 'Prévoir la formation initiale'],
            'offboarding' => ['Récupérer le matériel confié', 'Désactiver les accès professionnels', 'Transmettre les dossiers en cours', 'Finaliser les documents de départ'],
        ];
        $timestamp = now();
        foreach (DB::table('users')->where('role', 'employee')->pluck('uuid') as $employeeId) {
            $rows = [];
            foreach ($defaults as $phase => $titles) {
                foreach ($titles as $title) {
                    $rows[] = [
                        'uuid' => (string) Str::uuid(),
                        'employee_id' => $employeeId,
                        'phase' => $phase,
                        'title' => $title,
                        'created_by' => null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }
            DB::table('employee_lifecycle_tasks')->insert($rows);
        }

        Schema::create('hr_audit_logs', function (Blueprint $table): void {
            $table->uuid()->primary();
            $table->foreignUuid('actor_id')->nullable()->references('uuid')->on('users')->nullOnDelete();
            $table->foreignUuid('employee_id')->nullable()->references('uuid')->on('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('entity_type', 100);
            $table->string('entity_id', 64)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_audit_logs');
        Schema::dropIfExists('employee_lifecycle_tasks');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['job_title', 'hired_at']);
        });
    }
};
