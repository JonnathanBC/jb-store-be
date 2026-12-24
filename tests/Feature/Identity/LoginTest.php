<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_issues_bearer_token_for_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'ANA@example.com',
            'password' => 'Secret123!',
            'device_name' => 'web',
        ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'user' => ['id', 'email', 'first_name', 'last_name', 'role'],
                ],
            ])
            ->assertJsonPath('data.user.email', 'ana@example.com');

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'web',
        ]);
    }

    public function test_login_rejects_invalid_password_without_creating_token(): void
    {
        User::factory()->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::Customer,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword',
            'device_name' => 'web',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
