<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class Controller
{
    protected function created(mixed $data, array $headers = [], ?string $message = null): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $response = $data
                ->response()
                ->setStatusCode(201)
                ->withHeaders($headers);

            if ($message !== null) {
                $response->header('X-Message', $message);
            }

            return $response;
        }

        if ($data instanceof Arrayable) {
            $data = $data->toArray();
        }

        $response = response()->json($data, 201, $headers);

        if ($message !== null) {
            $response->header('X-Message', $message);
        }

        return $response;
    }

    protected function success(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        if ($data instanceof JsonResource) {
            return $data
                ->response()
                ->setStatusCode($status)
                ->withHeaders($headers);
        }

        if ($data instanceof Arrayable) {
            $data = $data->toArray();
        }

        return response()->json($data, $status, $headers);
    }
}
