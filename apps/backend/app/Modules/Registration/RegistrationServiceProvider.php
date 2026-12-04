<?php

namespace App\Modules\Registration;

use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Identity\Support\ClientIp;
use App\Modules\Registration\Listeners\ConfirmPendingRegistrations;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class RegistrationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Kebijakan usia selain adults_only belum ada (TBD §20) → tolak boot, jangan diam-diam
        // menerima data peserta <18 (§16, AC16).
        if (config('bukajalan.registration.age_policy') !== 'adults_only') {
            throw new InvalidArgumentException('BJ_AGE_POLICY hanya mendukung "adults_only" sampai kebijakan usia/wali diputuskan.');
        }

        // Email terbukti → konfirmasi semua registrasi pending milik user (sinkron, setelah commit).
        Event::listen(EmailVerified::class, ConfirmPendingRegistrations::class);

        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(
            (int) config('bukajalan.registration.submit_per_minute', 5)
        )->by('reg:'.ClientIp::of($request)));
    }
}
