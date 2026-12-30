<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiResponse
{
    public static function success(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => array_merge(self::meta(), $meta),
        ], $status);
    }

    public static function error(
        string $code,
        string $message,
        int $status,
        array $details = [],
    ): JsonResponse {
        $payload = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'request_id' => self::requestId(),
            ],
        ];

        if ($details !== []) {
            $payload['error']['details'] = $details;
        }

        return response()->json($payload, $status);
    }

    /**
     * @return array{request_id: string, demo_mode: bool}
     */
    public static function meta(): array
    {
        return [
            'request_id' => self::requestId(),
            'demo_mode' => (bool) config('moov.demo_mode'),
        ];
    }

    public static function requestId(): string
    {
        $request = request();

        if ($request instanceof Request) {
            $existing = $request->attributes->get('request_id');
            if (is_string($existing) && $existing !== '') {
                return $existing;
            }
        }

        return (string) str()->uuid();
    }
}
