<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Notification\Services\OutboxWriter;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\Support\RegistrationStateMachine;
use Illuminate\Support\Facades\DB;

/**
 * Konfirmasi registrasi setelah email terverifikasi — kuota ATOMIK (AC03, AC04).
 *
 * - Pending verification tidak memesan kuota; kapasitas dihitung di sini.
 * - Baris lab dikunci FOR UPDATE → konfirmasi pada lab yang sama berjalan serial,
 *   sehingga dua request untuk slot terakhir tidak keduanya confirmed.
 * - Idempoten: registrasi yang bukan pending dikembalikan apa adanya.
 * - Niat consent dari formulir baru dicatat sekarang (email terbukti milik pengguna).
 */
final class ConfirmRegistration
{
    public function __construct(
        private ConsentService $consents,
        private OutboxWriter $outbox,
    ) {}

    public function __invoke(string $registrationId): Registration
    {
        return DB::transaction(function () use ($registrationId) {
            $reg = Registration::query()->whereKey($registrationId)->lockForUpdate()->firstOrFail();

            if ($reg->status !== Registration::PENDING) {
                return $reg;
            }

            $lab = Lab::query()->whereKey($reg->lab_id)
                ->where('program_id', $reg->program_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->grantConsentIntent($reg);

            if ($this->hasFreeSeat($lab)) {
                $this->markConfirmed($reg, 'registration.confirmed');
            } else {
                RegistrationStateMachine::assertCan($reg->status, Registration::WAITLISTED);
                $reg->forceFill(['status' => Registration::WAITLISTED, 'waitlisted_at' => now()])->save();
                $this->notify($reg, 'registration.waitlisted');
            }

            return $reg;
        });
    }

    /** Dipanggil di dalam transaksi yang SUDAH memegang lock baris lab. */
    public function hasFreeSeat(Lab $lab): bool
    {
        if ($lab->status !== 'open') {
            return false;
        }

        // Locking read: membaca versi terbaru yang sudah di-commit (bukan snapshot lama).
        $taken = Registration::query()
            ->where('lab_id', $lab->id)
            ->where('status', Registration::CONFIRMED)
            ->lockForUpdate()
            ->count();

        return $taken < $lab->capacity;
    }

    /** Dipanggil di dalam transaksi yang SUDAH memegang lock baris lab & registrasi. */
    public function markConfirmed(Registration $reg, string $template): void
    {
        RegistrationStateMachine::assertCan($reg->status, Registration::CONFIRMED);

        $reg->forceFill(['status' => Registration::CONFIRMED, 'confirmed_at' => now()])->save();
        Passport::query()->firstOrCreate(['registration_id' => $reg->id], ['status' => 'active']);

        $this->notify($reg, $template);
    }

    private function grantConsentIntent(Registration $reg): void
    {
        if ($reg->consent_policy_version === null) {
            return;
        }

        $user = $reg->user()->firstOrFail();
        $this->consents->grant($user, 'service', $reg->consent_policy_version);

        if ($reg->follow_up_opt_in) {
            $this->consents->grant($user, 'follow_up', $reg->consent_policy_version);
        }
    }

    private function notify(Registration $reg, string $template): void
    {
        // event_key deterministik → email status tidak terkirim ganda saat retry (AC15).
        $this->outbox->enqueue($reg->user()->firstOrFail(), $template, "{$template}:{$reg->id}", $reg->id);
    }
}
