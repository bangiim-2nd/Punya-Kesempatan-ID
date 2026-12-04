<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use App\Modules\Identity\Models\StaffMfa;
use App\Modules\Identity\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Autentikasi staf Admin Center (Blueprint §5, §9, §16):
 * sandi + MFA TOTP wajib, akun harus aktif & punya penugasan role. Terpisah dari
 * login peserta (BJ_LOGIN_METHOD tidak berlaku untuk staf).
 */
final class StaffAuth
{
    private static ?string $dummyHash = null;

    public function isStaff(User $user): bool
    {
        return $user->isActive() && $user->roleAssignments()->exists();
    }

    /** null untuk email tak dikenal, sandi salah, bukan staf, atau belum punya sandi — respons identik. */
    public function attempt(string $email, string $password): ?User
    {
        $user = User::query()->where('normalized_email', User::normalizeEmail($email))->first();
        $valid = Hash::check($password, $user?->password ?? (self::$dummyHash ??= Hash::make('bj-dummy')));

        if (! $valid || $user === null || $user->password === null || ! $this->isStaff($user)) {
            return null;
        }

        return $user;
    }

    public function confirmedMfa(User $user): ?StaffMfa
    {
        return StaffMfa::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->first();
    }

    /** Mulai (atau ulangi) pendaftaran MFA yang belum dikonfirmasi. @return string secret base32 */
    public function startEnrollment(User $user): string
    {
        $mfa = StaffMfa::query()->firstOrNew(['user_id' => $user->id]);
        if ($mfa->confirmed_at !== null) {
            throw new \LogicException('MFA sudah aktif.');
        }
        if (! $mfa->exists || $mfa->secret === null) {
            $mfa->secret = Totp::generateSecret();
            $mfa->save();
        }

        return $mfa->secret;
    }

    /** @return list<string>|null kode pemulihan (plaintext, tampil SEKALI) atau null bila kode TOTP salah */
    public function confirmEnrollment(User $user, string $code): ?array
    {
        return DB::transaction(function () use ($user, $code) {
            $mfa = StaffMfa::query()->where('user_id', $user->id)->whereNull('confirmed_at')->lockForUpdate()->first();
            $step = $mfa === null ? null : Totp::verify($mfa->secret, $code);
            if ($step === null) {
                return null;
            }

            $mfa->forceFill(['confirmed_at' => now(), 'last_used_step' => $step])->save();

            return $this->regenerateRecoveryCodes($user);
        });
    }

    /** Verifikasi kode TOTP (anti-replay) atau kode pemulihan (sekali pakai). */
    public function verifyChallenge(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $mfa = StaffMfa::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->lockForUpdate()->first();
            if ($mfa === null) {
                return false;
            }

            $step = Totp::verify($mfa->secret, $code, $mfa->last_used_step);
            if ($step !== null) {
                $mfa->forceFill(['last_used_step' => $step])->save();

                return true;
            }

            $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');
            if (strlen($normalized) !== 10) {
                return false;
            }

            return DB::table('staff_recovery_codes')
                ->where('user_id', $user->id)
                ->where('code_hash', hash('sha256', $normalized))
                ->whereNull('used_at')
                ->update(['used_at' => now()]) === 1;
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        DB::table('staff_recovery_codes')->where('user_id', $user->id)->delete();

        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $plain = strtolower(Str::random(10));
            $codes[] = substr($plain, 0, 5).'-'.substr($plain, 5);
            DB::table('staff_recovery_codes')->insert([
                'id' => (string) Str::ulid(),
                'user_id' => $user->id,
                'code_hash' => hash('sha256', $plain),
            ]);
        }

        return $codes;
    }
}
