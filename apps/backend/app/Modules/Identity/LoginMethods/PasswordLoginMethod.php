<?php

namespace App\Modules\Identity\LoginMethods;

use App\Models\User;
use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Support\LoginResult;
use Illuminate\Support\Facades\Hash;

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

    public function attempt(array $input): LoginResult
    {
        $user = User::query()->where('normalized_email', User::normalizeEmail($input['email']))->first();
        $hash = $user?->password ?? (self::$dummyHash ??= Hash::make('bj-dummy-password'));

        $valid = Hash::check($input['password'], $hash);

        if (! $valid || $user === null || ! $user->isActive() || $user->password === null || $user->email_verified_at === null) {
            return LoginResult::failed();
        }

        return LoginResult::authenticated($user);
    }
}
