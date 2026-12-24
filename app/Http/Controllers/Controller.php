<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class Controller
{
    protected function created(mixed $data, array $headers = [], ?string $message = null): JsonResponse
    {
        $response = $this->jsonResponse($data, 201, $headers);

        if ($message !== null) {
            $response->header('X-Message', $message);
        }

        return $response;
    }

    protected function success(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return $this->jsonResponse($data, $status, $headers);
    }

    private function jsonResponse(mixed $data, int $status, array $headers): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        } elseif ($data instanceof Arrayable) {
            $data = $data->toArray();
        }

        return response()->json($data, $status, $headers);
    }
}
