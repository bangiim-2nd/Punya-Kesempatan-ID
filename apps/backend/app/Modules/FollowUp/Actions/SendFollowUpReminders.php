<?php

namespace App\Modules\FollowUp\Actions;

use App\Models\User;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Identity\Models\Consent;
use App\Modules\Notification\Services\OutboxWriter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pengingat checkpoint yang jatuh tempo — HANYA bila (§8.4, §16, AC11):
 * - paspor aktif & registrasi confirmed (registrasi batal → tidak ada pengingat; review privacy E05/E06 P1),
 * - consent follow_up aktif.
 * Satu email per checkpoint per pemberian consent: event_key memuat id consent, sehingga
 * opt-in ulang setelah opt-out dapat menerima pengingat lagi (review privacy MINOR 4).
 * Email tidak memuat isi rencana.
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
            ->whereHas('passport', fn (Builder $q) => $q->where('status', 'active')
                ->whereHas('registration', fn (Builder $r) => $r->where('status', 'confirmed')))
            ->with('passport.registration:id,user_id')
            ->get();

        foreach ($due as $followUp) {
            $userId = $followUp->passport->registration->user_id;

            $consentId = Consent::query()->where('user_id', $userId)->where('purpose', 'follow_up')
                ->whereNull('withdrawn_at')->latest('granted_at')->value('id');
            if ($consentId === null) {
                continue;
            }

            $user = User::query()->find($userId);
            if ($user !== null && $this->outbox->enqueue($user, 'followup.reminder', "followup.reminder:{$followUp->id}:{$consentId}", $followUp->id)) {
                $queued++;
            }
        }

        return $queued;
    }
}
