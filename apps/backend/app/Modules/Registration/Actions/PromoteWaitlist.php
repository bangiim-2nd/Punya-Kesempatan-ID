<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Registration\Models\Registration;
use Illuminate\Support\Facades\DB;

/**
 * Promosi daftar tunggu FIFO saat ada kursi kosong (Blueprint §8.1; ADR-005/011).
 * Idempoten & aman konkuren: lab dikunci (semua perubahan kursi lab ini serial),
 * kandidat diambil FOR UPDATE, kapasitas dihitung ulang sebelum setiap promosi.
 */
final class PromoteWaitlist
{
    public function __construct(private ConfirmRegistration $confirm) {}

    /** @return int jumlah registrasi yang dipromosikan */
    public function __invoke(string $labId): int
    {
        return DB::transaction(function () use ($labId) {
            $lab = Lab::query()->whereKey($labId)->lockForUpdate()->firstOrFail(); // lab dulu (urutan LabLock)

            return $this->withinLock($lab);
        }, attempts: 3);
    }

    /** Untuk pemanggil yang sudah memegang lock lab dalam transaksinya sendiri. */
    public function withinLock(Lab $lab): int
    {
        $promoted = 0;

        while ($this->confirm->hasFreeSeat($lab)) {
            $next = Registration::query()
                ->where('lab_id', $lab->id)
                ->where('status', Registration::WAITLISTED)
                ->orderBy('waitlisted_at')
                ->orderBy('id')
                ->lockForUpdate() // lock lab sudah menyerialkan promosi pada lab ini
                ->first();

            if ($next === null) {
                break;
            }

            $this->confirm->markConfirmed($next, 'registration.promoted');
            $promoted++;
        }

        return $promoted;
    }
}
