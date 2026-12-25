<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Models\User;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const RESET_PASS_ENDPOINT = '/api/v1/auth/reset-password';

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('password');
    }

    public function test_it_resets_password_deletes_token_revokes_sanctum_tokens_and_returns_flat_200(): void
    {
        Event::fake([PasswordReset::class]);

        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('ClaveVieja123'),
        ]);

        // Tokens previos de Sanctum que deben quedar revocados tras el reset.
        $user->createToken('web');
        $user->createToken('mobile');
        $this->assertDatabaseCount('personal_access_tokens', 2);

        $token = Password::broker()->createToken($user);

        $response = $this->postJson(self::RESET_PASS_ENDPOINT, [
            'token' => $token,
            'email' => '  ANA@EXAMPLE.COM  ',
            'password' => 'ClaveNueva123',
            'password_confirmation' => 'ClaveNueva123',
        ]);

        $response
            ->assertStatus(200)
            ->assertExactJson([
                'status' => 'reset',
            ]);

        $user->refresh();
        $this->assertTrue(Hash::check('ClaveNueva123', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'ana@example.com',
        ]);

        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event): bool => $event->user->is($user));
    }

    public function test_it_rejects_invalid_token_and_keeps_old_password(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('ClaveVieja123'),
        ]);

        Password::broker()->createToken($user);

        $response = $this->postJson(self::RESET_PASS_ENDPOINT, [
            'token' => 'token-invalido',
            'email' => 'ana@example.com',
            'password' => 'ClaveNueva123',
            'password_confirmation' => 'ClaveNueva123',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $user->refresh();
        $this->assertTrue(Hash::check('ClaveVieja123', $user->password));
        $this->assertTrue(
            DB::table('password_reset_tokens')->where('email', 'ana@example.com')->exists()
        );
    }

    public function test_it_requires_password_confirmation_and_returns_422(): void
    {
        $response = $this->postJson(self::RESET_PASS_ENDPOINT, [
            'token' => 'cualquier-token',
            'email' => 'ana@example.com',
            'password' => 'ClaveNueva123',
            'password_confirmation' => 'NoCoincide123',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_it_rate_limits_reset_password_requests(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::RESET_PASS_ENDPOINT, [
                'token' => 'token-invalido',
                'email' => 'limite@example.com',
                'password' => 'ClaveNueva123',
                'password_confirmation' => 'ClaveNueva123',
            ])->assertUnprocessable();
        }

        $this->postJson(self::RESET_PASS_ENDPOINT, [
            'token' => 'token-invalido',
            'email' => 'limite@example.com',
            'password' => 'ClaveNueva123',
            'password_confirmation' => 'ClaveNueva123',
        ])->assertTooManyRequests();
    }
}
