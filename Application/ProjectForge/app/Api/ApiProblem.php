<?php

namespace App\Api;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiProblem extends HttpException
{
    public function __construct(int $status, public readonly string $apiCode)
    {
        parent::__construct($status);
    }

    public static function response(Throwable $error)
    {
        $status = match (true) {
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            $error instanceof ValidationException => 422,
            $error instanceof QueryException => 503,
            default => 500,
        };
        $code = $error instanceof self ? $error->apiCode : match ($status) {
            400 => 'invalid_json', 401 => 'invalid_identity', 403 => 'forbidden', 404 => 'resource_not_found', 405 => 'method_not_allowed',
            413 => 'payload_too_large', 415 => 'unsupported_media_type', 422 => 'validation_failed', 429 => 'rate_limited',
            503 => $error instanceof QueryException ? 'dependency_unavailable' : 'authority_unavailable',
            default => 'internal_error',
        };
        $correlationId = (string) Uuid::uuid7();
        Log::log($status >= 500 ? 'error' : 'notice', 'Scoped API request denied', ['correlationId' => $correlationId, 'status' => $status, 'exceptionType' => class_basename($error)]);

        $headers = $error instanceof HttpExceptionInterface ? array_filter($error->getHeaders(), fn ($name) => in_array(strtolower($name),
            ['retry-after', 'allow', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset'], true), ARRAY_FILTER_USE_KEY) : [];

        return response()->json(['error' => ['code' => $code, 'message' => 'The request could not be completed.', 'fields' => (object) []],
            'correlationId' => $correlationId], $status)->withHeaders([...$headers, 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
