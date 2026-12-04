<?php

namespace App\Modules\Identity\Support;

use App\Models\User;

/** Hasil percobaan login yang tidak membocorkan keberadaan akun. */
final readonly class LoginResult
{
    private function __construct(
        public string $outcome,          // link_sent | authenticated | failed
        public ?User $user = null,
    ) {}

    /** Email-link: selalu sama, ada akun atau tidak. */
    public static function linkSent(): self
    {
        return new self('link_sent');
    }

    public static function authenticated(User $user): self
    {
        return new self('authenticated', $user);
    }

    /** Password salah ATAU akun tidak ada — pesan identik. */
    public static function failed(): self
    {
        return new self('failed');
    }
}
