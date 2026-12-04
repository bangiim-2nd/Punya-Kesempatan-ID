<?php

namespace App\Modules\FollowUp\Actions;

use App\Models\User;
use App\Modules\ActionPlan\Actions\SubmitProgress;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\FollowUp\Models\FollowUp;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Respons sukarela pada checkpoint (§8.4). `skip` = lewati tanpa laporan; status lain
 * menjadi laporan kemajuan pada rencana aktif (self-report, tetap butuh review — AC08).
 */
final class RespondFollowUp
{
    public function __construct(private SubmitProgress $submit) {}

    public function __invoke(User $user, FollowUp $followUp, string $status, ?string $note = null): FollowUp
    {
        return DB::transaction(function () use ($user, $followUp, $status, $note) {
            $locked = FollowUp::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['responded', 'skipped'], true)) {
                return $locked; // idempoten
            }
            if ($locked->due_at->isFuture()) {
                throw ApiException::stateConflict('Checkpoint ini belum jatuh tempo.');
            }

            if ($status !== 'skip') {
                $plan = ActionPlan::query()->where('passport_id', $locked->passport_id)->where('status', 'active')->first();
                if ($plan === null) {
                    throw ApiException::stateConflict('Simpan rencana My Next Step terlebih dahulu.');
                }
                // Rencana sudah terverifikasi: checkpoint cukup dicatat ditanggapi — tidak ada
                // laporan baru yang bisa "membatalkan" verifikasi (review QA P4).
                if ($plan->progress_status !== 'verified') {
                    ($this->submit)($user, $plan, $status, $note);
                }
            }

            $locked->forceFill([
                'status' => $status === 'skip' ? 'skipped' : 'responded',
                'completed_at' => now(),
            ])->save();

            return $locked;
        });
    }
}
