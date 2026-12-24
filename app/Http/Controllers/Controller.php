<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function created(mixed $data, string $message = 'Creado'): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => $data,
        ], 201);
    }

    protected function success(mixed $data): JsonResponse
    {
        return response()->json([
            'data' => $data,
        ], 200);
    }
}
