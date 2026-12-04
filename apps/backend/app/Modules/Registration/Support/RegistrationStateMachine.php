<?php

namespace App\Modules\Registration\Support;

use App\Modules\Registration\Models\Registration as R;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * State machine registrasi — Blueprint §8.2. Transisi lain ditolak (409 STATE_CONFLICT).
 *
 *   pending_verification → confirmed | waitlisted | expired | cancelled
 *   waitlisted           → confirmed | cancelled
 *   confirmed            → cancelled
 */
final class RegistrationStateMachine
{
    private const ALLOWED = [
        R::PENDING => [R::CONFIRMED, R::WAITLISTED, R::EXPIRED, R::CANCELLED],
        R::WAITLISTED => [R::CONFIRMED, R::CANCELLED],
        R::CONFIRMED => [R::CANCELLED],
        R::EXPIRED => [],
        R::CANCELLED => [],
    ];

    public static function can(string $from, string $to): bool
    {
        return in_array($to, self::ALLOWED[$from] ?? [], true);
    }

    public static function assertCan(string $from, string $to): void
    {
        if (! self::can($from, $to)) {
            throw new ConflictHttpException("Transisi {$from} → {$to} tidak diizinkan.");
        }
    }
}
