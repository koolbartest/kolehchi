<?php

namespace App\Http\Concerns;

use Illuminate\Http\JsonResponse;

/**
 * استاندارد Response طبق API_ENDPOINT_PLAN_V1.md.
 */
trait ApiResponses
{
    protected function success(mixed $data = [], array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => (object) $meta,
        ], $status);
    }

    protected function fail(string $code, string $message, array $fields = [], int $status = 422): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'fields' => (object) $fields,
            ],
        ], $status);
    }
}
