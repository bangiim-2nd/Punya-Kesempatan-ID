<?php

namespace App\Modules\Identity\Events;

/**
 * Email terbukti dimiliki pengguna (token verify_email / login / password_reset).
 * E04 mendengarkan event ini untuk mengonfirmasi registrasi pending (kuota atomik).
 * Hanya membawa ID — tanpa email/token.
 */
final readonly class EmailVerified
{
    public function __construct(public string $userId, public string $purpose) {}
}
