<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private const REGISTER_ENDPOINT = '/api/v1/auth/register';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_register_happy_path_creates_customer_and_returns_token(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson(self::REGISTER_ENDPOINT, [
                'first_name' => '  Ana  ',
                'last_name' => '  Pérez  ',
                'email' => '  ANA@EXAMPLE.COM  ',
                'password' => 'Secret123!',
                'password_confirmation' => 'Secret123!',
                'device_name' => 'samsung-s24',
            ]);

        $response
            ->assertStatus(201)
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'first_name',
                    'last_name',
                    'email',
                    'role',
                ],
            ])
            ->assertJsonPath('user.email', 'ana@example.com')
            ->assertJsonPath('user.first_name', 'Ana')
            ->assertJsonPath('user.last_name', 'Pérez')
            ->assertJsonPath('user.role', UserRole::Customer->value);

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'role' => UserRole::Customer->value,
            'remember_token' => null,
        ]);

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('Secret123!', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_register_fails_when_email_already_exists(): void
    {
        User::factory()->create([
            'email' => 'dup@example.com',
        ]);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson(self::REGISTER_ENDPOINT, [
                'first_name' => 'Luis',
                'last_name' => 'Gómez',
                'email' => '  DUP@EXAMPLE.COM  ',
                'password' => 'Secret123!',
            ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_register_rate_limit_blocks_after_five_attempts_per_minute(): void
    {
        $ip = '10.0.0.99';
        $payload = [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'same@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $expectedStatus = $attempt === 1 ? 201 : 422;

            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(self::REGISTER_ENDPOINT, $payload)
                ->assertStatus($expectedStatus);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        RateLimiter::clear('register');
    }
}
