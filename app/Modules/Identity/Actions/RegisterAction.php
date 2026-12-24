<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\DTOs\AuthResultData;
use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegisterAction
{

    public function handle(
        string $email,
        string $password,
        string $deviceName,
        string $first_name,
        string $last_name
    ): AuthResultData
    {
        $normalizedEmail = mb_strtolower(trim($email));

        $user = DB::transaction(function () use (
            $normalizedEmail,
            $password,
            $first_name,
            $last_name,
        ): User {
            if (User::query()->where('email', $normalizedEmail)->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['El usuario ya está registrado.'],
                ]);
            }

            return User::create([
                'first_name' => trim($first_name),
                'last_name' => trim($last_name),
                'email' => $normalizedEmail,
                'password' => Hash::make($password),
                'role' => UserRole::Customer->value,
            ]);
        });

        $resolvedDevice = $deviceName ?: 'web';
        $token = $user->createToken($resolvedDevice, abilities: ['customer'])->plainTextToken;

        return new AuthResultData(user: $user, token: $token);
    }
}
