<?php

use App\Modules\ActionPlan\ActionPlanServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Passport\PassportServiceProvider;
use App\Modules\Registration\RegistrationServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    RegistrationServiceProvider::class,
    PassportServiceProvider::class,
    ActionPlanServiceProvider::class,
];
