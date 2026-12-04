<?php

namespace App\Modules\Registration\Support;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Registration\Models\Registration;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Urutan lock TUNGGAL untuk semua perubahan kursi: baris LAB dulu, baru REGISTRASI
 * (review QA E04 PENTING-1). Confirm, Cancel, dan PromoteWaitlist semuanya lewat sini
 * sehingga tidak ada siklus lock → tidak ada deadlock antar-aksi.
 *
 * Jaring pengaman: DB::transaction(attempts: 3) me-retry error deadlock/serialisasi.
 */
final class LabLock
{
    /**
     * @template T
     *
     * @param  Closure(Lab, Registration): T  $callback  dijalankan di dalam transaksi, lab & registrasi sudah terkunci
     * @return T
     */
    public static function forRegistration(string $registrationId, Closure $callback): mixed
    {
        for ($try = 0; $try < 3; $try++) {
            try {
                return DB::transaction(function () use ($registrationId, $callback) {
                    $labId = Registration::query()->whereKey($registrationId)->value('lab_id')
                        ?? throw (new ModelNotFoundException)->setModel(Registration::class, [$registrationId]);

                    $lab = Lab::query()->whereKey($labId)->lockForUpdate()->firstOrFail();          // 1. lab
                    $reg = Registration::query()->whereKey($registrationId)->lockForUpdate()->firstOrFail(); // 2. registrasi

                    if ($reg->lab_id !== $lab->id) {
                        // Pending mengganti lab di sela baca & lock → ulangi dengan lab baru.
                        throw new LabChanged;
                    }

                    return $callback($lab, $reg);
                }, attempts: 3);
            } catch (LabChanged) {
                continue;
            }
        }

        throw new RuntimeException('Lab registrasi terus berubah; coba lagi.');
    }
}
