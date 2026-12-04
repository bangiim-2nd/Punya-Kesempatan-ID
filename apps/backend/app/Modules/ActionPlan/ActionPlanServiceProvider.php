<?php

namespace App\Modules\ActionPlan;

use App\Modules\FollowUp\Listeners\StopFollowUpsOnOptOut;
use App\Modules\Identity\Events\ConsentWithdrawn;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** ActionPlan & FollowUp (E06). */
class ActionPlanServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Opt-out tindak lanjut menghentikan pengingat (AC11).
        Event::listen(ConsentWithdrawn::class, StopFollowUpsOnOptOut::class);
    }
}
