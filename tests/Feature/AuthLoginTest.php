<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_receive_a_jwt(): void
    {
        config(['jwt.secret' => str_repeat('test-secret-', 4)]);
        $user = User::factory()->create([
            'email' => 'employee@example.test',
            'password' => 'employee-password',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'employee-password',
        ])
            ->assertOk()
            ->assertJsonPath('user.uuid', $user->uuid)
            ->assertJsonPath('user.role', 'employee')
            ->assertJsonPath('token_type', 'bearer')
            ->assertJsonStructure(['access_token'])
            ->assertJsonMissingPath('user.password');

        $this->assertNotNull($user->fresh()->last_login_at);
    }
}
