<?php

namespace App\Modules\Identity\LoginMethods;

use App\Models\User;
use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Support\LoginResult;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Login email + kata sandi (alternatif ADR-003, BJ_LOGIN_METHOD=password).
 * Akun tanpa kata sandi (mis. baru terverifikasi) memakai alur "atur kata sandi"
 * berbasis token email yang sama.
 */
final class PasswordLoginMethod implements LoginMethod
{
    /** Hash dummy agar waktu respons akun-tidak-ada ≈ akun-ada. */
    private static ?string $dummyHash = null;

    public function name(): string
    {
        return 'password';
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:120'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /** Batas percobaan gagal per akun (anti credential stuffing lintas IP). */
    public const MAX_FAILURES = 5;

    public const DECAY_SECONDS = 900;

    public function attempt(array $input): LoginResult
    {
        $normalized = User::normalizeEmail($input['email']);
        $throttleKey = 'pw-login:'.hash('sha256', $normalized);

        // Terkunci sementara → respons identik dengan sandi salah (tidak membocorkan akun).
        // Hash tetap dihitung agar waktu respons serupa.
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILURES)) {
            Hash::check($input['password'], self::$dummyHash ??= Hash::make('bj-dummy-password'));

            return LoginResult::failed();
        }

        $user = User::query()->where('normalized_email', $normalized)->first();
        $hash = $user?->password ?? (self::$dummyHash ??= Hash::make('bj-dummy-password'));

        $valid = Hash::check($input['password'], $hash);

        if (! $valid || $user === null || ! $user->isActive() || $user->password === null || $user->email_verified_at === null) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return LoginResult::failed();
        }

        RateLimiter::clear($throttleKey);

        return LoginResult::authenticated($user);
    }
}
