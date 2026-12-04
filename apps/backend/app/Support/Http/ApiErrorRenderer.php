<?php

namespace App\Support\Http;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Error envelope API v1 (Blueprint §12):
 * {"error":{"code","message","fields","request_id"}}
 * Pesan internal/exception tidak pernah dikirim ke klien.
 */
final class ApiErrorRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$status, $code, $message, $fields] = match (true) {
            $e instanceof ApiException => [$e->status, $e->errorCode, $e->getMessage(), $e->fields],
            $e instanceof ValidationException => [422, 'VALIDATION_FAILED', 'Periksa kembali isian Anda.', $e->errors()],
            $e instanceof ModelNotFoundException => [404, 'NOT_FOUND', 'Data tidak ditemukan.', []],
            $e instanceof AuthenticationException => [401, 'UNAUTHENTICATED', 'Sesi tidak sah atau telah berakhir.', []],
            $e instanceof AuthorizationException => [403, 'FORBIDDEN', 'Akses tidak diizinkan.', []],
            $e instanceof ThrottleRequestsException => [429, 'RATE_LIMITED', 'Terlalu banyak permintaan. Coba lagi sebentar.', []],
            $e instanceof HttpExceptionInterface => $this->fromHttpStatus($e->getStatusCode()),
            default => [500, 'INTERNAL_ERROR', 'Terjadi kesalahan pada server.', []],
        };

        $response = new JsonResponse(['error' => [
            'code' => $code,
            'message' => $message,
            'fields' => $fields ?: new \stdClass,
            'request_id' => Context::get('request_id') ?? $request->headers->get(AssignRequestId::HEADER),
        ]], $status);

        if ($e instanceof HttpExceptionInterface) {
            foreach (['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'] as $h) {
                if (isset($e->getHeaders()[$h])) {
                    $response->headers->set($h, (string) $e->getHeaders()[$h]);
                }
            }
        }

        return $response;
    }

    /** @return array{int, string, string, array<string, mixed>} */
    private function fromHttpStatus(int $status): array
    {
        return match ($status) {
            404 => [404, 'NOT_FOUND', 'Data tidak ditemukan.', []],
            405 => [405, 'METHOD_NOT_ALLOWED', 'Metode tidak didukung.', []],
            409 => [409, 'STATE_CONFLICT', 'Permintaan bertentangan dengan status saat ini.', []],
            default => [$status, 'HTTP_ERROR', 'Permintaan tidak dapat diproses.', []],
        };
    }
}
