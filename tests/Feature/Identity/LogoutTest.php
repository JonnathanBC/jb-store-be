<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private const LOGOUT_ENDPOINT = '/api/v1/auth/logout';

    public function test_logout_revokes_current_bearer_token_and_removes_it_from_database(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $plainTextToken = $user->createToken('web', ['customer'])->plainTextToken;
        $tokenId = (int) explode('|', $plainTextToken, 2)[0];

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $tokenId,
            'tokenable_id' => $user->id,
            'name' => 'web',
        ]);

        $response = $this->withToken($plainTextToken)
            ->postJson(self::LOGOUT_ENDPOINT);

        $response
            ->assertOk()
            ->assertJsonPath('revoked', true);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $tokenId,
        ]);

        $this->assertNull(PersonalAccessToken::find($tokenId));
    }

    public function test_logout_does_not_revoke_tokens_from_other_devices(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'role' => UserRole::Customer,
        ]);

        $webToken = $user->createToken('web', ['customer'])->plainTextToken;
        $mobileToken = $user->createToken('mobile', ['customer'])->plainTextToken;

        $webTokenId = (int) explode('|', $webToken, 2)[0];
        $mobileTokenId = (int) explode('|', $mobileToken, 2)[0];

        $this->withToken($webToken)
            ->postJson(self::LOGOUT_ENDPOINT)
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $webTokenId]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $mobileTokenId]);
    }

    public function test_logout_rejects_unauthenticated_request(): void
    {
        $this->postJson(self::LOGOUT_ENDPOINT)
            ->assertUnauthorized();
    }
}
