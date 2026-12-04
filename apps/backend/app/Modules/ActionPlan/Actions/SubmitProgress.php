<?php

namespace App\Modules\ActionPlan\Actions;

use App\Models\User;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Laporan kemajuan oleh peserta (self-report, §8.4).
 * - Hanya untuk versi rencana AKTIF milik pelapor.
 * - `self_reported_done` ≠ verified: menunggu review petugas ter-scope (AC08).
 * - Rencana yang sudah verified tidak menerima laporan baru (buat versi baru).
 */
final class SubmitProgress
{
    public function __invoke(User $reporter, ActionPlan $plan, string $status, ?string $note = null): ProgressUpdate
    {
        if (! in_array($status, ProgressUpdate::REPORTABLE, true)) {
            throw new InvalidArgumentException('Status laporan tidak sah.'); // 'verified' tidak pernah dari peserta
        }

        return DB::transaction(function () use ($reporter, $plan, $status, $note) {
            $locked = ActionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'active') {
                throw ApiException::stateConflict('Rencana ini sudah digantikan versi baru.');
            }
            if ($locked->progress_status === 'verified') {
                throw ApiException::stateConflict('Rencana ini sudah terverifikasi. Buat rencana berikutnya untuk langkah baru.');
            }

            $update = ProgressUpdate::query()->create([
                'action_plan_id' => $locked->id,
                'reporter_id' => $reporter->id,
                'reported_status' => $status,
                'note' => $note,
                'submitted_at' => now(),
            ]);

            $locked->forceFill(['progress_status' => $status])->save();

            return $update;
        });
    }
}
