<?php

namespace App\Modules\ActionPlan\Actions;

use App\Models\User;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\ActionPlan\Models\Verification;
use App\Modules\Catalog\Models\Lab;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Review petugas atas laporan "selesai menurut peserta" (§8.4, AC08).
 *
 * - Hanya follow_up_officer ter-scope pada lab/program peserta; tidak boleh memverifikasi
 *   laporannya sendiri. Super Admin tidak otomatis berwenang (deny by default).
 * - verified / needs_revision: hanya untuk laporan TERBARU berstatus self_reported_done
 *   pada versi rencana AKTIF.
 * - revoked: mencabut verifikasi yang berlaku (baris baru; verifications append-only).
 * - Diaudit. Endpoint HTTP-nya di Admin Center (E07, sesi staf + MFA).
 */
final class ReviewProgress
{
    public function __construct(private AuditLogger $audit) {}

    public function __invoke(User $officer, string $progressUpdateId, string $decision, ?string $reason = null): Verification
    {
        if (! in_array($decision, Verification::DECISIONS, true)) {
            throw new InvalidArgumentException('Keputusan tidak sah.');
        }

        return DB::transaction(function () use ($officer, $progressUpdateId, $decision, $reason) {
            $update = ProgressUpdate::query()->whereKey($progressUpdateId)->firstOrFail();
            $plan = ActionPlan::query()->whereKey($update->action_plan_id)->lockForUpdate()->firstOrFail();
            $labId = DB::table('passports')
                ->join('registrations', 'registrations.id', '=', 'passports.registration_id')
                ->where('passports.id', $plan->passport_id)
                ->value('registrations.lab_id');

            $lab = Lab::query()->findOrFail($labId);
            if (! $officer->hasRoleForLab('follow_up_officer', $lab)) {
                throw new AuthorizationException('Bukan petugas tindak lanjut untuk peserta ini.');
            }
            if ($update->reporter_id === $officer->id) {
                throw new AuthorizationException('Tidak boleh memverifikasi laporan sendiri.');
            }

            $latest = ProgressUpdate::query()->where('action_plan_id', $plan->id)
                ->orderByDesc('submitted_at')->orderByDesc('id')->value('id');
            $current = Verification::query()->where('progress_update_id', $update->id)
                ->orderByDesc('verified_at')->orderByDesc('id')->value('decision');

            if ($decision === 'revoked') {
                if ($current !== 'verified') {
                    throw ApiException::stateConflict('Tidak ada verifikasi berlaku untuk dicabut.');
                }
            } elseif ($plan->status !== 'active' || $update->id !== $latest || $update->reported_status !== 'self_reported_done') {
                throw ApiException::stateConflict('Hanya laporan "selesai" terbaru pada rencana aktif yang dapat direview.');
            }

            $verification = Verification::query()->create([
                'progress_update_id' => $update->id,
                'reviewer_id' => $officer->id,
                'decision' => $decision,
                'reason' => $reason,
                'verified_at' => now(),
            ]);

            $plan->forceFill(['progress_status' => match ($decision) {
                'verified' => 'verified',
                default => 'needs_revision',
            }])->save();

            $this->audit->record($officer->id, 'progress.'.$decision, 'progress_update', $update->id, [
                'status' => $decision,
            ]);

            return $verification;
        });
    }
}
