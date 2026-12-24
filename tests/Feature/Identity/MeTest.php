<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MeTest extends TestCase
{
    use RefreshDatabase;

    private const ME_ENDPOINT = '/api/v1/users/me';

    public function test_me_returns_authenticated_user_as_flat_json(): void
    {
        $user = User::factory()->create([
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $token = $user->createToken('web', ['customer'])->plainTextToken;

        $response = $this->withToken($token)
            ->getJson(self::ME_ENDPOINT);

        $response
            ->assertOk()
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('password')
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('first_name', $user->first_name)
            ->assertJsonPath('last_name', $user->last_name)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('role', UserRole::Customer->value);
    }

    public function test_me_rejects_unauthenticated_request(): void
    {
        $this->getJson(self::ME_ENDPOINT)
            ->assertUnauthorized();
    }

    public function test_me_rejects_revoked_token(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $token = $user->createToken('web', ['customer'])->plainTextToken;
        $user->tokens()->delete();

        $this->withToken($token)
            ->getJson(self::ME_ENDPOINT)
            ->assertUnauthorized();
    }
}
