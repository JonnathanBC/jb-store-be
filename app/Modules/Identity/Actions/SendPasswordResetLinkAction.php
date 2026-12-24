<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use Illuminate\Support\Facades\Password;

final class SendPasswordResetLinkAction
{
    public function handle(string $email): void
    {
        // En API pública respondemos igual exista o no el correo (anti-enumeración).
        Password::broker()->sendResetLink(['email' => $email]);
    }
}
