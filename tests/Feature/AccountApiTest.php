<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_change_their_own_password(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'password' => 'initial-password',
        ]);

        $this->actingAs($employee, 'api')
            ->patchJson('/api/v1/account/password', [
                'current_password' => 'initial-password',
                'password' => 'updated-password',
                'password_confirmation' => 'updated-password',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Mot de passe modifié avec succès.');

        $this->assertTrue(Hash::check('updated-password', $employee->fresh()->password));
    }

    public function test_employee_cannot_change_password_without_the_current_password(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'password' => 'initial-password',
        ]);

        $this->actingAs($employee, 'api')
            ->patchJson('/api/v1/account/password', [
                'current_password' => 'incorrect-password',
                'password' => 'updated-password',
                'password_confirmation' => 'updated-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('initial-password', $employee->fresh()->password));
    }
}
