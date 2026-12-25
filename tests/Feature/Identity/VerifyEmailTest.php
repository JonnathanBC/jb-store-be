<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\URL;

final class VerifyEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('verification');
    }

    public function test_it_rate_limits_verify_email_with_429(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'ana@example.com',
        ]);

        $url = URL::temporarySignedRoute(
            'identity.auth.verify-email',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->email),
            ],
        );

        $ip = '10.0.0.50';
        RateLimiter::clear('ip:'.$ip);

        for ($i = 0; $i < 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->getJson($url)
                ->assertStatus(200);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->getJson($url)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);
    }
}
