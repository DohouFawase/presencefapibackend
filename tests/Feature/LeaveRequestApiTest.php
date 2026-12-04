<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveRequestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_submit_a_leave_request_and_an_admin_can_approve_it(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $administrator = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($employee, 'api')
            ->postJson('/api/v1/leave-requests', [
                'type' => 'paid_leave',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
                'reason' => 'Congé familial',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.type', 'paid_leave');

        $leaveRequestId = $response->json('data.uuid');
        $this->assertDatabaseHas('leave_requests', [
            'uuid' => $leaveRequestId,
            'user_id' => $employee->uuid,
            'status' => 'pending',
        ]);
        $this->assertCount(1, $administrator->notifications);

        $this->actingAs($administrator, 'api')
            ->patchJson("/api/v1/admin/leave-requests/{$leaveRequestId}", [
                'status' => 'approved',
                'admin_comment' => 'Approuvé',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.admin_comment', 'Approuvé');

        $this->assertDatabaseHas('leave_requests', [
            'uuid' => $leaveRequestId,
            'reviewed_by' => $administrator->uuid,
            'status' => 'approved',
        ]);
        $this->assertCount(1, $employee->fresh()->notifications);

        $this->actingAs($employee, 'api')
            ->getJson('/api/v1/leave-requests')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'approved');
    }

    public function test_employee_cannot_submit_overlapping_pending_or_approved_requests(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        LeaveRequest::create([
            'user_id' => $employee->uuid,
            'type' => 'paid_leave',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => 'pending',
        ]);

        $this->actingAs($employee, 'api')
            ->postJson('/api/v1/leave-requests', [
                'type' => 'sick_leave',
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-14',
            ])
            ->assertConflict();

        $this->assertDatabaseCount('leave_requests', 1);
    }

    public function test_employee_cannot_review_a_leave_request(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $leaveRequest = LeaveRequest::create([
            'user_id' => $employee->uuid,
            'type' => 'unpaid_leave',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'status' => 'pending',
        ]);

        $this->actingAs($employee, 'api')
            ->patchJson("/api/v1/admin/leave-requests/{$leaveRequest->uuid}", [
                'status' => 'approved',
            ])
            ->assertForbidden();

        $this->assertSame('pending', $leaveRequest->fresh()->status);
    }
}
