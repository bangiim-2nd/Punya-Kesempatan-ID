<?php

namespace App\Modules\ActionPlan\Events;

/**
 * Rencana tindakan valid tersimpan → sumber stempel Start (§8.3).
 * Dipicu oleh modul ActionPlan (E06) setelah commit. Start tidak menunggu Explore/Connect.
 */
final readonly class ActionPlanSaved
{
    public function __construct(public string $passportId, public string $actionPlanId) {}
}
