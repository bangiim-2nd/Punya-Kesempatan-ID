<?php

namespace App\Modules\FollowUp\Actions;

use App\Models\User;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Notification\Services\OutboxWriter;
use Illuminate\Support\Facades\DB;

/**
 * Pengingat checkpoint yang jatuh tempo — HANYA bila consent follow_up aktif (§8.4, §16, AC11).
 * Satu email per checkpoint (event_key `followup.reminder:{id}` idempoten).
 * Email tidak memuat isi rencana; hanya ajakan membuka portal + cara berhenti.
 */
final class SendFollowUpReminders
{
    public function __construct(private OutboxWriter $outbox) {}

    /** @return int jumlah pengingat yang diantrekan */
    public function __invoke(): int
    {
        $queued = 0;

        $due = FollowUp::query()
            ->where('status', 'scheduled')
            ->where('due_at', '<=', now())
            ->where('due_at', '>', now()->subDays(14)) // checkpoint basi tidak diingatkan
            ->get();

        foreach ($due as $followUp) {
            $userId = DB::table('passports')
                ->join('registrations', 'registrations.id', '=', 'passports.registration_id')
                ->where('passports.id', $followUp->passport_id)
                ->value('registrations.user_id');

            $optedIn = DB::table('consents')->where('user_id', $userId)
                ->where('purpose', 'follow_up')->whereNull('withdrawn_at')->exists();
            if (! $optedIn) {
                continue;
            }

            $user = User::query()->find($userId);
            if ($user !== null && $this->outbox->enqueue($user, 'followup.reminder', "followup.reminder:{$followUp->id}", $followUp->id)) {
                $queued++;
            }
        }

        return $queued;
    }
}
