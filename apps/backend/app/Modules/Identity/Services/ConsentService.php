<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Events\ConsentWithdrawn;
use App\Modules\Identity\Models\Consent;
use App\Support\Privacy\PrivacyLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Consent versioned & append-only (Blueprint §16).
 * `service` (syarat layanan) dan `follow_up` (tindak lanjut sukarela) selalu terpisah:
 * memberi satu tidak pernah menyiratkan yang lain.
 */
final class ConsentService
{
    /** Idempoten untuk purpose + versi notice yang sama selama masih aktif. */
    public function grant(User $user, string $purpose, ?string $policyVersion = null): Consent
    {
        $version = $policyVersion ?? (string) config('bukajalan.privacy_notice_version');

        $active = fn () => Consent::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('policy_version', $version)
            ->whereNull('withdrawn_at')
            ->first();

        try {
            return DB::transaction(fn () => $active() ?? Consent::query()->create([
                'user_id' => $user->id,
                'purpose' => $purpose,
                'policy_version' => $version,
                'granted_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // Grant bersamaan: unique `uq_consent_active` menjamin satu baris aktif.
            // Locking read → versi ter-commit terbaru, bukan snapshot lama (QA E04 MINOR 7).
            return Consent::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->where('policy_version', $version)
                ->whereNull('withdrawn_at')
                ->lockForUpdate()
                ->firstOrFail();
        }
    }

    /** @return int jumlah consent aktif yang dicabut */
    public function withdraw(User $user, string $purpose): int
    {
        $count = 0;

        DB::transaction(function () use ($user, $purpose, &$count) {
            $active = Consent::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('withdrawn_at')
                ->lockForUpdate()
                ->get();

            foreach ($active as $consent) {
                $consent->withdrawn_at = now();
                $consent->save();
                $count++;
            }

            if ($count > 0) {
                DB::afterCommit(fn () => event(new ConsentWithdrawn($user->id, $purpose)));
                // Ledger di luar DB: penarikan diterapkan ulang bila DB dipulihkan dari backup (E08 M3).
                DB::afterCommit(fn () => PrivacyLedger::append('consent_withdrawn', $user->id, ['purpose' => $purpose]));
            }
        });

        return $count;
    }

    public function hasActive(User $user, string $purpose): bool
    {
        return Consent::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('withdrawn_at')
            ->exists();
    }
}
