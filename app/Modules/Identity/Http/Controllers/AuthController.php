<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\LoginAction;
use App\Modules\Identity\Actions\RegisterAction;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Resources\MeResource;

use Illuminate\Http\JsonResponse;

final class AuthController extends Controller
{

    public function login(LoginRequest $request, LoginAction $loginAction): JsonResponse
    {
        $validated = $request->validated();

        $deviceName = $validated['device_name']
            ?? ($request->userAgent() ? str($request->userAgent())->limit(80, '')->toString() : 'web');

        $result = $loginAction->handle(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            deviceName: $deviceName,
        );

        return $this->success([
            'token' => $result->token,
            'user' => new MeResource($result->user),
        ]);
    }
}
