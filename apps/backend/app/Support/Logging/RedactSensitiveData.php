<?php

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Processor redaksi log (Blueprint §16: jangan mencatat token/email; review privacy E01 #9).
 * Menyamarkan:
 * - alamat email,
 * - token 64 karakter (sesi, verifikasi) dan parameter ?t= / token=,
 * - nilai pada kunci sensitif (password, token, cookie, authorization, X-BFF-Auth, X-Session-Ref, email).
 */
class RedactSensitiveData implements ProcessorInterface
{
    private const MASK = '[REDACTED]';

    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'token', 'plain', 't',
        'session', 'session_token', 'cookie', 'authorization', 'x-bff-auth', 'x-session-ref',
        'email', 'normalized_email', 'remember_token',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::redactString($record->message),
            context: self::redactArray($record->context),
            extra: self::redactArray($record->extra),
        );
    }

    public static function redactString(string $value): string
    {
        $value = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', self::MASK, $value) ?? $value;
        $value = preg_replace('/([?&](?:t|token)=)[^&\s"\']+/i', '$1'.self::MASK, $value) ?? $value;

        return preg_replace('/\b[A-Za-z0-9]{64}\b/', self::MASK, $value) ?? $value;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function redactArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $data[$key] = self::MASK;
            } elseif (is_string($value)) {
                $data[$key] = self::redactString($value);
            } elseif (is_array($value)) {
                $data[$key] = self::redactArray($value);
            }
        }

        return $data;
    }
}
