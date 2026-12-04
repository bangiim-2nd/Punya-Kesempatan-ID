<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->assertSafeDeploymentConfig();
        $this->configureRateLimiting();

        // Cegah lazy loading (N+1), atribut hilang, dan mass assignment yang dibuang diam-diam.
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function configureRateLimiting(): void
    {
        // Konten publik read-only (Blueprint §12). Limit per IP; cache Next.js
        // menyerap sebagian besar trafik dari portal.
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }

    /**
     * Fail-fast: tolak boot staging/production dengan konfigurasi berbahaya (§16).
     * Mencegah .env.example lokal tersalin apa adanya ke server.
     */
    private function assertSafeDeploymentConfig(): void
    {
        if (! $this->app->environment(['production', 'staging'])) {
            return;
        }

        $secret = (string) config('bukajalan.bff_service_secret');

        $problems = array_keys(array_filter([
            'APP_DEBUG harus false' => (bool) config('app.debug'),
            'LOG_LEVEL tidak boleh debug' => config('logging.channels.'.config('logging.default').'.level') === 'debug',
            'MAIL_MAILER tidak boleh log/array' => in_array(config('mail.default'), ['log', 'array'], true),
            'SESSION_SECURE_COOKIE harus true' => config('session.secure') !== true,
            'SESSION_ENCRYPT harus true' => config('session.encrypt') !== true,
            'BFF_SERVICE_SECRET minimal 32 karakter dan bukan placeholder' => strlen($secret) < 32 || str_starts_with($secret, 'change-me'),
        ]));

        if ($problems !== []) {
            throw new RuntimeException('Konfigurasi deployment tidak aman: '.implode('; ', $problems).'.');
        }
    }
}
