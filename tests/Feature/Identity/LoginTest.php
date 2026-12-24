<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_ENDPOINT = '/api/auth/login';

    public function test_login_issues_bearer_token_for_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $response = $this->postJson(self::LOGIN_ENDPOINT, [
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
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $response = $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword',
            'device_name' => 'web',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rate_limit_blocks_after_five_attempts_per_minute(): void
    {
        User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $ip = '10.0.0.99';
        $payload = [
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'device_name' => 'web',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(self::LOGIN_ENDPOINT, $payload)
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(self::LOGIN_ENDPOINT, $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        RateLimiter::clear('login');
    }
}
