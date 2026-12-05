<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Notification\Services\OutboxWriter;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\Support\LabLock;
use App\Modules\Registration\Support\RegistrationStateMachine;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Pembatalan oleh peserta (owner). Melepaskan tempat dan — bila dikonfigurasi —
 * mempromosikan daftar tunggu tertua dalam transaksi yang sama (§8.1).
 * Lock lab → registrasi (LabLock) agar tidak deadlock dengan Confirm/Promote.
 * Pembatalan ulang bersifat idempoten (status cancelled dikembalikan apa adanya).
 */
final class CancelRegistration
{
    public function __construct(
        private PromoteWaitlist $promote,
        private OutboxWriter $outbox,
    ) {}

    /** @param  bool  $byStaff  pembatalan oleh program manager (beralasan, diaudit) tidak terikat batas waktu peserta */
    public function __invoke(string $registrationId, bool $byStaff = false): Registration
    {
        return LabLock::forRegistration($registrationId, function (Lab $lab, Registration $reg) use ($byStaff) {
            if ($reg->status === Registration::CANCELLED) {
                return $reg;
            }

            if (! RegistrationStateMachine::can($reg->status, Registration::CANCELLED)) {
                throw ApiException::stateConflict('Registrasi dengan status ini tidak dapat dibatalkan.');
            }

            if (! $byStaff) {
                $this->assertBeforeCutoff($reg);
            }

            $wasConfirmed = $reg->status === Registration::CONFIRMED;

            $reg->forceFill(['status' => Registration::CANCELLED, 'cancelled_at' => now()])->save();
            Passport::query()->where('registration_id', $reg->id)->update(['status' => 'closed']);

            // Tindak lanjut berhenti bersama registrasi (review privacy E05/E06 P1): checkpoint
            // tidak lagi dijadwalkan & email pengingat yang masih antre dibatalkan.
            $followUpIds = DB::table('follow_ups')
                ->whereIn('passport_id', Passport::query()->where('registration_id', $reg->id)->select('id'))
                ->where('status', 'scheduled')
                ->pluck('id');
            DB::table('follow_ups')->whereIn('id', $followUpIds)->update(['status' => 'opted_out']);
            DB::table('notification_outbox')
                ->where('template', 'followup.reminder')
                ->whereIn('subject_id', $followUpIds)
                ->where('status', 'pending')
                ->update(['status' => 'failed', 'last_error_code' => 'REGISTRATION_CANCELLED']);

            $this->outbox->enqueue($reg->user()->firstOrFail(), 'registration.cancelled', "registration.cancelled:{$reg->id}", $reg->id);

            if ($wasConfirmed && config('bukajalan.registration.auto_promote_waitlist')) {
                $this->promote->withinLock($lab);
            }

            return $reg;
        });
    }

    private function assertBeforeCutoff(Registration $reg): void
    {
        $startsAt = $reg->program()->value('starts_at');
        if ($startsAt === null) {
            return;
        }

        $cutoff = now()->parse($startsAt)->subMinutes((int) config('bukajalan.registration.cancel_cutoff_minutes', 0));
        if (now()->greaterThanOrEqualTo($cutoff)) {
            throw ApiException::stateConflict('Batas waktu pembatalan sudah lewat.');
        }
    }
}
