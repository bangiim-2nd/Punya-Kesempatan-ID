<?php

namespace App\Modules\FollowUp\Listeners;

use App\Modules\Identity\Events\ConsentWithdrawn;
use Illuminate\Support\Facades\DB;

/**
 * Opt-out tindak lanjut → hentikan pengingat (AC11, review privacy E01/E03):
 * - checkpoint `scheduled` milik user → `opted_out`;
 * - email pengingat yang masih antre di outbox dibatalkan (`failed`/`OPTED_OUT`).
 * Respons sukarela tetap bisa dikirim lewat portal; hanya pengingat yang berhenti.
 */
final class StopFollowUpsOnOptOut
{
    public function handle(ConsentWithdrawn $event): void
    {
        if ($event->purpose !== 'follow_up') {
            return;
        }

        $passportIds = DB::table('passports')
            ->join('registrations', 'registrations.id', '=', 'passports.registration_id')
            ->where('registrations.user_id', $event->userId)
            ->pluck('passports.id');

        DB::table('follow_ups')
            ->whereIn('passport_id', $passportIds)
            ->where('status', 'scheduled')
            ->update(['status' => 'opted_out']);

        DB::table('notification_outbox')
            ->where('recipient_id', $event->userId)
            ->where('template', 'followup.reminder')
            ->where('status', 'pending')
            ->update(['status' => 'failed', 'last_error_code' => 'OPTED_OUT']);
    }
}
