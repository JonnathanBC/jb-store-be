<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Verified;

final class VerifyEmailAction
{
    /**
     * @throws AuthorizationException
     */
    public function handle(User $user, string $hash): bool
    {
        $expectedHash = sha1((string) $user->getEmailForVerification());

        if (! hash_equals($expectedHash, $hash)) {
            throw new AuthorizationException('El enlace de verificación no es válido.');
        }

        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        return true;
    }
}
