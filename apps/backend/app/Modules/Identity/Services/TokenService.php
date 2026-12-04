<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\EmailVerificationToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Token email sekali pakai (Blueprint §16):
 * hash sha256 di DB, kedaluwarsa 30 menit, dikonsumsi atomik via POST, tidak di-log.
 */
final class TokenService
{
    /**
     * Terbitkan token baru dan batalkan token lama yang belum terpakai untuk
     * tujuan yang sama (resend tidak menumpuk link aktif).
     *
     * @return string token plaintext — hanya untuk dimasukkan ke email, jangan disimpan/di-log
     */
    public function issue(User $user, string $purpose, ?string $subjectId = null): string
    {
        $plain = Str::random(64);

        DB::transaction(function () use ($user, $purpose, $plain, $subjectId) {
            EmailVerificationToken::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            EmailVerificationToken::query()->create([
                'user_id' => $user->id,
                'purpose' => $purpose,
                'subject_id' => $subjectId, // mis. registrasi yang diverifikasi (review E04 B1)
                'token_hash' => self::hash($plain),
                'expires_at' => now()->addMinutes((int) config('bukajalan.email_verification.ttl_minutes', 30)),
            ]);
        });

        return $plain;
    }

    /**
     * Konsumsi atomik: UPDATE bersyarat memastikan token hanya bisa dipakai sekali
     * walau dua request datang bersamaan.
     *
     * @param  list<string>  $purposes
     */
    public function consume(string $plain, array $purposes): ?EmailVerificationToken
    {
        if (strlen($plain) !== 64) {
            return null;
        }

        $hash = self::hash($plain);

        $affected = EmailVerificationToken::query()
            ->where('token_hash', $hash)
            ->whereIn('purpose', $purposes)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['used_at' => now()]);

        if ($affected !== 1) {
            return null;
        }

        return EmailVerificationToken::query()->with('user')->where('token_hash', $hash)->first();
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
