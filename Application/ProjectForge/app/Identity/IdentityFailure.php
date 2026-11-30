<?php

namespace App\Identity;

use GuzzleHttp\Exception\ClientException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class IdentityFailure
{
    public static function response(Throwable $e)
    {
        $status = match (true) {
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            $e instanceof ValidationException => 422,
            $e instanceof TokenMismatchException => 419,
            $e instanceof IdentityProviderException && is_array($e->getResponseBody()) && ($e->getResponseBody()['error'] ?? null) === 'invalid_grant' => 401,
            $e instanceof IdentityProviderException && in_array((int) $e->getCode(), [400, 401], true) => 401,
            $e instanceof ClientException && in_array($e->getResponse()->getStatusCode(), [400, 401], true) => 401,
            default => 503
        };
        $code = match ($status) {
            400,401 => 'invalid_identity',403,419 => 'forbidden',404 => 'resource_not_found',422 => 'validation_failed',429 => 'rate_limited',default => 'authority_unavailable'
        };
        $id = (string) Uuid::uuid7();
        Log::log($status >= 500 ? 'error' : 'notice', 'Identity admission denied', ['correlationId' => $id, 'status' => $status, 'exceptionType' => class_basename($e)]);

        return response()->json(['error' => ['code' => $code, 'message' => 'Identity request could not be admitted.', 'fields' => (object) []], 'correlationId' => $id], $status)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
