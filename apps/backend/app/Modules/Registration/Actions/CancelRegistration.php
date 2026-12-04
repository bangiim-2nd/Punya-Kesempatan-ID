<?php

namespace App\Modules\Registration\Actions;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Notification\Services\OutboxWriter;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\Support\RegistrationStateMachine;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Pembatalan oleh peserta (owner). Melepaskan tempat dan — bila dikonfigurasi —
 * mempromosikan daftar tunggu tertua dalam transaksi yang sama (§8.1).
 * Pembatalan ulang bersifat idempoten (status cancelled dikembalikan apa adanya).
 */
final class CancelRegistration
{
    public function __construct(
        private PromoteWaitlist $promote,
        private OutboxWriter $outbox,
    ) {}

    public function __invoke(string $registrationId): Registration
    {
        return DB::transaction(function () use ($registrationId) {
            $reg = Registration::query()->whereKey($registrationId)->lockForUpdate()->firstOrFail();

            if ($reg->status === Registration::CANCELLED) {
                return $reg;
            }

            if (! RegistrationStateMachine::can($reg->status, Registration::CANCELLED)) {
                throw ApiException::stateConflict('Registrasi dengan status ini tidak dapat dibatalkan.');
            }

            $this->assertBeforeCutoff($reg);

            $lab = Lab::query()->whereKey($reg->lab_id)->lockForUpdate()->firstOrFail();
            $wasConfirmed = $reg->status === Registration::CONFIRMED;

            $reg->forceFill(['status' => Registration::CANCELLED, 'cancelled_at' => now()])->save();
            Passport::query()->where('registration_id', $reg->id)->update(['status' => 'closed']);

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
