<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\Support\RegistrationStateMachine;
use Illuminate\Support\Facades\DB;

/**
 * pending_verification yang melewati batas → expired (§8.2 "token deadline").
 * Dihitung dari kiriman TERAKHIR (updated_at): kirim ulang memperpanjang batas (QA E04 MINOR 4).
 * Tidak mengirim email: alamat belum terbukti milik pendaftar (hindari spam ke pihak lain).
 */
final class ExpirePendingRegistrations
{
    /** @return int jumlah registrasi yang kedaluwarsa */
    public function __invoke(): int
    {
        $deadline = now()->subHours((int) config('bukajalan.registration.pending_ttl_hours', 72));
        $count = 0;

        Registration::query()
            ->where('status', Registration::PENDING)
            ->where('updated_at', '<', $deadline)
            ->pluck('id')
            ->each(function (string $id) use (&$count, $deadline) {
                DB::transaction(function () use ($id, &$count, $deadline) {
                    $reg = Registration::query()->whereKey($id)->lockForUpdate()->first();
                    // Cek ulang di bawah lock: bisa saja baru saja diverifikasi.
                    if ($reg === null || $reg->status !== Registration::PENDING || $reg->updated_at >= $deadline) {
                        return;
                    }
                    RegistrationStateMachine::assertCan($reg->status, Registration::EXPIRED);
                    $reg->forceFill(['status' => Registration::EXPIRED])->save();
                    $count++;
                });
            });

        return $count;
    }
}
