<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.frontend_url', 'http://localhost:3000');
        RateLimiter::clear('password');
    }

    public function test_it_sends_reset_link_with_frontend_url_and_returns_flat_202(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'ana@example.com',
        ]);

        // Prueba también la normalización de espacios y mayúsculas del FormRequest
        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => '  ANA@EXAMPLE.COM  ',
        ]);

        $response
            ->assertStatus(202)
            ->assertExactJson([
                'status' => 'sent',
            ]);

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use ($user): bool {
                $url = $notification->toMail($user)->actionUrl;

                return str_starts_with($url, 'http://localhost:3000/reset-password?token=')
                    && str_contains($url, 'email='.urlencode($user->email));
            }
        );
    }

    public function test_it_returns_same_202_for_non_existent_email_without_sending_notification(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'no-existe@example.com',
        ]);

        $response
            ->assertStatus(202)
            ->assertExactJson([
                'status' => 'sent',
            ]);

        Notification::assertNothingSent();
    }

    public function test_it_validates_email_format_and_returns_422(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'esto-no-es-un-email',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        Notification::assertNothingSent();
    }

    public function test_it_rate_limits_forgot_password_requests(): void
    {
        Notification::fake();

        User::factory()->create([
            'email' => 'limite@example.com',
        ]);

        // 5 peticiones permitidas por minuto según RateLimiter::for('password', ...)
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', [
                'email' => 'limite@example.com',
            ])->assertStatus(202);
        }

        // La 6ta petición debe responder 429 Too Many Requests
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'limite@example.com',
        ])->assertTooManyRequests();
    }
}
