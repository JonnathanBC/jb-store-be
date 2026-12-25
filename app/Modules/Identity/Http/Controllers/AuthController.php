<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\LoginAction;
use App\Modules\Identity\Actions\RegisterAction;
use App\Modules\Identity\Actions\ResetPasswordAction;
use App\Modules\Identity\Actions\SendPasswordResetLinkAction;
use App\Modules\Identity\Actions\VerifyEmailAction;
use App\Modules\Identity\Http\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Modules\Identity\Http\Resources\MeResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function register(RegisterRequest $request, RegisterAction $registerAction): JsonResponse
    {
        $validated = $request->validated();

        $deviceName = $validated['device_name']
            ?? ($request->userAgent() ? str($request->userAgent())->limit(80, '')->toString() : 'web');

        $result = $registerAction->handle(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            deviceName: (string) $deviceName,
            first_name: (string) $validated['first_name'],
            last_name: (string) $validated['last_name'],
        );

        return $this->created([
            'token' => $result->token,
            'user' => new MeResource($result->user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $token = $user->currentAccessToken();

            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        return $this->success(['revoked' => true]);
    }

    public function forgotPassword(
        ForgotPasswordRequest $request,
        SendPasswordResetLinkAction $action,
    ): JsonResponse {
        $action->handle((string) $request->validated('email'));
        return $this->success(['status' => 'sent'], 202);
    }

    public function resetPassword(
        ResetPasswordRequest $request,
        ResetPasswordAction $action,
    ): JsonResponse {
        /** @var array{token: string, email: string, password: string} $payload */
        $payload = $request->validated();

        $action->handle($payload);

        return $this->success(['status' => 'reset'], 200);
    }

    public function verifyEmail(
        int $id,
        string $hash,
        VerifyEmailAction $action,
    ): JsonResponse {
        /** @var User $user */
        $user = User::query()->findOrFail($id);

        $verifiedNow = $action->handle($user, $hash);

        return $this->success([
            'status' => $verifiedNow ? 'verified' : 'already_verified',
        ], 200);
    }
}
