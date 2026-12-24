<?php

namespace App\Modules\Identity\DTOs;

use App\Modules\Identity\Models\User;

final readonly class AuthResultData
{
    public function __construct(
        public User $user,
        public string $token,
    ) {}
}
