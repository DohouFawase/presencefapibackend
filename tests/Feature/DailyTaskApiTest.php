<?php

namespace Tests\Feature;

use App\Models\DailyTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyTaskApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_create_list_complete_and_delete_own_daily_tasks(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $otherEmployee = User::factory()->create(['role' => 'employee']);

        $task = $this->actingAs($employee, 'api')
            ->postJson('/api/v1/daily-tasks', [
                'task_date' => '2026-12-04',
                'title' => 'Préparer le rapport du jour',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Préparer le rapport du jour')
            ->assertJsonPath('data.completed', false)
            ->json('data');

        DailyTask::create([
            'user_id' => $otherEmployee->uuid,
            'task_date' => '2026-12-04',
            'title' => 'Tâche privée',
        ]);
        DailyTask::create([
            'user_id' => $employee->uuid,
            'task_date' => '2026-12-05',
            'title' => 'Tâche du lendemain',
        ]);

        $this->getJson('/api/v1/daily-tasks?date=2026-12-04')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $task['uuid']);

        $this->patchJson("/api/v1/daily-tasks/{$task['uuid']}", ['completed' => true])
            ->assertOk()
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.completed_at', fn ($value) => is_string($value));

        $this->actingAs($otherEmployee, 'api')
            ->patchJson("/api/v1/daily-tasks/{$task['uuid']}", ['completed' => false])
            ->assertNotFound();

        $this->actingAs($employee, 'api')
            ->deleteJson("/api/v1/daily-tasks/{$task['uuid']}")
            ->assertOk();

        $this->assertDatabaseMissing('daily_tasks', ['uuid' => $task['uuid']]);
    }

    public function test_daily_task_requires_a_valid_date_and_title(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($employee, 'api')
            ->postJson('/api/v1/daily-tasks', [
                'task_date' => 'not-a-date',
                'title' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['task_date', 'title']);

        $this->assertDatabaseCount('daily_tasks', 0);
    }

    public function test_daily_task_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/daily-tasks?date=2026-12-04')->assertUnauthorized();
    }
}
