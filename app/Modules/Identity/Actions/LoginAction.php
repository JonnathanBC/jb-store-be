<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\DTOs\AuthResultData;
use App\Modules\Identity\Models\User;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginAction
{

    public function handle(string $email, string $password, string $deviceName): AuthResultData
    {
        $normalizedEmail = strtolower(trim($email));

        $user = User::query()
            ->where('email', $normalizedEmail)
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales no son válidas.'],
            ]);
        }

        $resolvedDevice = $deviceName ?: 'web';
        // $abilities = [$user->role->value]; // o ['customer'] si aún no usas el rol en abilities

        $token = $user->createToken($resolvedDevice, abilities: ['customer'])->plainTextToken;

        return new AuthResultData(user: $user, token: $token);
    }
}
