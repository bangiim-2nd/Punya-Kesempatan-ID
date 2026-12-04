<?php

namespace App\Modules\Identity\Events;

/**
 * Email terbukti dimiliki pengguna (token verify_email / login / password_reset).
 * E04 mendengarkan event ini untuk mengonfirmasi registrasi pending (kuota atomik).
 * Hanya membawa ID — tanpa email/token.
 */
final readonly class EmailVerified
{
    /**
     * @param  ?string  $subjectId  untuk purpose verify_email: registrasi yang tautannya diklik.
     *                              Konfirmasi registrasi HANYA boleh memakai ini (review E04 B1).
     */
    public function __construct(public string $userId, public string $purpose, public ?string $subjectId = null) {}
}
