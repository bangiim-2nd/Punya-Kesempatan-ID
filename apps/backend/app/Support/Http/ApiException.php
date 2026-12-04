<?php

namespace App\Support\Http;

use RuntimeException;

/**
 * Error domain dengan kode API eksplisit (Blueprint §12): INVALID_LAB,
 * REGISTRATION_CLOSED, STATE_CONFLICT, IDEMPOTENCY_MISMATCH, NOT_ELIGIBLE, ...
 * Dirender oleh ApiErrorRenderer ke envelope standar.
 */
class ApiException extends RuntimeException
{
    /** @param  array<string, list<string>>  $fields */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    public static function invalidLab(): self
    {
        return new self(422, 'INVALID_LAB', 'Pilihan lab tidak tersedia.', ['lab_code' => ['Pilih lab yang tersedia.']]);
    }

    public static function registrationClosed(): self
    {
        return new self(409, 'REGISTRATION_CLOSED', 'Pendaftaran program ini sedang tidak dibuka.');
    }

    public static function stateConflict(string $message = 'Permintaan bertentangan dengan status registrasi saat ini.'): self
    {
        return new self(409, 'STATE_CONFLICT', $message);
    }
}
