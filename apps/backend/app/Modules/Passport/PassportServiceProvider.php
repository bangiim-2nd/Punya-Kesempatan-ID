<?php

namespace App\Modules\Passport;

use App\Modules\ActionPlan\Events\ActionPlanSaved;
use App\Modules\Participation\Events\AttendanceConfirmed;
use App\Modules\Passport\Events\PathSelected;
use App\Modules\Passport\Listeners\IssueStamps;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class PassportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Stempel hanya dari domain event aktivitas tervalidasi (§8.3, AC07).
        Event::listen(PathSelected::class, [IssueStamps::class, 'onPathSelected']);
        Event::listen(AttendanceConfirmed::class, [IssueStamps::class, 'onAttendanceConfirmed']);
        Event::listen(ActionPlanSaved::class, [IssueStamps::class, 'onActionPlanSaved']);
    }
}
