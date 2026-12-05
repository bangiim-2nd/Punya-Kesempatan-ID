<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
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

    /**
     * Satu aturan untuk semua jalur promosi (batal peserta/staf, anonimisasi, manual, kapasitas):
     * hanya program `published` yang kegiatannya BELUM dimulai — tidak ada email "kamu
     * terkonfirmasi" untuk acara yang sudah lewat/ditutup (review QA E08 M2/M3).
     */
    public static function programAllowsPromotion(Lab $lab): bool
    {
        $program = Program::query()->find($lab->program_id, ['id', 'status', 'starts_at']);

        return $program !== null && $program->status === 'published'
            && ($program->starts_at === null || $program->starts_at->isFuture());
    }

    /** Untuk pemanggil yang sudah memegang lock lab dalam transaksinya sendiri. */
    public function withinLock(Lab $lab): int
    {
        if (! self::programAllowsPromotion($lab)) {
            return 0;
        }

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
