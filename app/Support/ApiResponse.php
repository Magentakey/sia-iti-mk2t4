<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200, ?array $meta = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'code' => $status,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
            'error' => null,
        ], $status);
    }

    public static function error(string $message, int $status, string $type, mixed $details = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $status,
            'message' => $message,
            'data' => null,
            'meta' => null,
            'error' => ['type' => $type, 'details' => $details],
        ], $status);
    }
}
