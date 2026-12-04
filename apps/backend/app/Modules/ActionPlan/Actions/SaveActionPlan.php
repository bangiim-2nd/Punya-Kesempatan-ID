<?php

namespace App\Modules\ActionPlan\Actions;

use App\Modules\ActionPlan\Events\ActionPlanSaved;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\Passport\Models\Passport;
use Illuminate\Support\Facades\DB;

/**
 * Simpan My Next Step sebagai VERSI BARU (§8.4, AC08; critical-patterns §3).
 * - Paspor dikunci → versi berurutan & satu versi aktif (juga dijaga unique DB).
 * - Versi lama `superseded`; verifikasinya tetap melekat pada versi lama (tidak diwarisi).
 * - Versi baru mulai `not_started`.
 * - Setelah commit → ActionPlanSaved → stempel Start (sekali, idempoten).
 *
 * @param  array{goal: string, action: string, barrier?: ?string, due_date?: ?string, support_needed?: ?string}  $data
 */
final class SaveActionPlan
{
    public function __invoke(Passport $passport, array $data): ActionPlan
    {
        return DB::transaction(function () use ($passport, $data) {
            $locked = Passport::query()->whereKey($passport->id)->where('status', 'active')->lockForUpdate()->firstOrFail();

            $current = ActionPlan::query()->where('passport_id', $locked->id)->where('status', 'active')->lockForUpdate()->first();
            $nextVersion = (int) ActionPlan::query()->where('passport_id', $locked->id)->max('version') + 1;

            // Tutup versi lama DULU: unique (passport_id, active_marker) hanya mengizinkan satu aktif.
            $current?->forceFill(['status' => 'superseded'])->save();

            $plan = ActionPlan::query()->create([
                'passport_id' => $locked->id,
                'version' => $nextVersion,
                'goal' => $data['goal'],
                'action' => $data['action'],
                'barrier' => $data['barrier'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'support_needed' => $data['support_needed'] ?? null,
                'status' => 'active',
                'progress_status' => 'not_started',
                'supersedes_id' => $current?->id,
            ]);

            DB::afterCommit(fn () => event(new ActionPlanSaved($locked->id, $plan->id)));

            return $plan;
        });
    }
}
