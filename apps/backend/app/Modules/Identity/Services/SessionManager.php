<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\ParticipantSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Sesi opaque peserta (ADR-003).
 * - Token baru setiap login (perlindungan session fixation).
 * - Disimpan sha256; resolve memeriksa kedaluwarsa, pencabutan, status akun.
 * - Logout = revoke di server (bukan sekadar hapus cookie).
 */
final class SessionManager
{
    /** @return array{token: string, expires_at: CarbonImmutable} */
    public function start(User $user): array
    {
        $plain = Str::random(64);
        $now = CarbonImmutable::now();
        $expires = $now->addHours((int) config('bukajalan.session.ttl_hours', 168));

        ParticipantSession::query()->create([
            'user_id' => $user->id,
            'token_hash' => TokenService::hash($plain),
            'created_at' => $now,
            'last_seen_at' => $now,
            'expires_at' => $expires,
        ]);

        return ['token' => $plain, 'expires_at' => $expires];
    }

    public function resolve(?string $plain): ?User
    {
        if ($plain === null || strlen($plain) !== 64) {
            return null;
        }

        $session = ParticipantSession::query()
            ->with('user')
            ->where('token_hash', TokenService::hash($plain))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($session === null || ! $session->user?->isActive()) {
            return null;
        }

        // Kurangi write: perbarui last_seen paling sering tiap N menit.
        if ($session->last_seen_at->lt(now()->subMinutes((int) config('bukajalan.session.touch_minutes', 5)))) {
            $session->forceFill(['last_seen_at' => now()])->save();
        }

        return $session->user;
    }

    public function revoke(?string $plain): void
    {
        if ($plain === null || strlen($plain) !== 64) {
            return;
        }

        ParticipantSession::query()
            ->where('token_hash', TokenService::hash($plain))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeAllFor(User $user): void
    {
        ParticipantSession::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}
