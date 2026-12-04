<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Notification\Services\OutboxWriter;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\Support\LabLock;
use App\Modules\Registration\Support\RegistrationStateMachine;

/**
 * Konfirmasi registrasi setelah email (registrasi ITU) terverifikasi — kuota ATOMIK (AC03, AC04).
 *
 * - Pending verification tidak memesan kuota; kapasitas dihitung di sini.
 * - Lock lab → registrasi (LabLock): konfirmasi/pembatalan pada lab yang sama serial
 *   dan tanpa siklus lock (review QA E04 PENTING-1).
 * - Program tidak published lagi / lab ditutup → expired, tanpa email (PENTING-3).
 * - Idempoten: registrasi yang bukan pending dikembalikan apa adanya.
 * - Niat consent dari formulir baru dicatat sekarang (pemilik email mengklik tautannya).
 */
final class ConfirmRegistration
{
    public function __construct(
        private ConsentService $consents,
        private OutboxWriter $outbox,
    ) {}

    public function __invoke(string $registrationId): Registration
    {
        return LabLock::forRegistration($registrationId, function (Lab $lab, Registration $reg) {
            if ($reg->status !== Registration::PENDING) {
                return $reg;
            }

            $programPublished = Program::query()->whereKey($reg->program_id)->where('status', 'published')->exists();
            if (! $programPublished || $lab->status === 'closed') {
                RegistrationStateMachine::assertCan($reg->status, Registration::EXPIRED);
                $reg->forceFill(['status' => Registration::EXPIRED])->save();

                return $reg;
            }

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
