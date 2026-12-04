<?php

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Support\LoginResult;

/**
 * Mekanisme login peserta — TBD (ADR-003), dipilih lewat BJ_LOGIN_METHOD.
 *
 * Kontrak keamanan untuk setiap implementasi:
 * - Respons tidak boleh membedakan "akun ada" vs "tidak ada" (anti-enumerasi).
 * - Tidak pernah mencatat kredensial/token ke log.
 * - Hanya akun berstatus active yang dapat masuk.
 */
interface LoginMethod
{
    /** 'email_link' | 'password' */
    public function name(): string;

    /** Aturan validasi untuk payload POST /auth/login. */
    public function rules(): array;

    /** @param  array<string, mixed>  $input  sudah tervalidasi */
    public function attempt(array $input): LoginResult;
}
