<?php

namespace App\Modules\Passport\Listeners;

use App\Modules\ActionPlan\Events\ActionPlanSaved;
use App\Modules\Participation\Events\AttendanceConfirmed;
use App\Modules\Passport\Actions\StampIssuer;
use App\Modules\Passport\Events\PathSelected;
use Illuminate\Support\Facades\DB;

/**
 * Domain event → stempel (§8.3). Semua event dipicu SETELAH commit aktivitas sumbernya.
 * - Explore  ← PathSelected (pilihan jalur sah)
 * - Connect  ← AttendanceConfirmed (fasilitator ter-scope; verified_by wajib)
 * - Start    ← ActionPlanSaved (rencana valid; E06)
 * Tidak ada prasyarat antar misi: Connect tidak butuh Explore, Start tidak butuh keduanya.
 */
final class IssueStamps
{
    public function __construct(private StampIssuer $issuer) {}

    public function onPathSelected(PathSelected $event): void
    {
        $this->issuer->award($event->passportId, 'explore', 'path_selection', $event->pathHistoryId);
    }

    public function onAttendanceConfirmed(AttendanceConfirmed $event): void
    {
        $passportId = DB::table('passports')->where('registration_id', $event->registrationId)->value('id');
        if ($passportId !== null) {
            $this->issuer->award($passportId, 'connect', 'attendance', $event->attendanceId, $event->facilitatorId);
        }
    }

    public function onActionPlanSaved(ActionPlanSaved $event): void
    {
        $this->issuer->award($event->passportId, 'start', 'action_plan', $event->actionPlanId);
    }
}
