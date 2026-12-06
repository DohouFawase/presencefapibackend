<?php

namespace App\Services\Hr;

use App\Models\EmployeeLifecycleTask;

class EmployeeLifecycleDefaults
{
    public const TASKS = [
        'onboarding' => ['Signer les documents d’embauche', 'Créer les accès professionnels', 'Présenter les règles et procédures', 'Prévoir la formation initiale'],
        'offboarding' => ['Récupérer le matériel confié', 'Désactiver les accès professionnels', 'Transmettre les dossiers en cours', 'Finaliser les documents de départ'],
    ];

    public function createFor(string $employeeId, ?string $createdBy = null): void
    {
        foreach (self::TASKS as $phase => $titles) {
            foreach ($titles as $title) {
                EmployeeLifecycleTask::query()->firstOrCreate([
                    'employee_id' => $employeeId,
                    'phase' => $phase,
                    'title' => $title,
                ], ['created_by' => $createdBy]);
            }
        }
    }
}
