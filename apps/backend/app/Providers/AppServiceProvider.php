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
        // Dibalik (review privacy E03 B5): SEMUA environment diperiksa kecuali local/testing,
        // sehingga nama env tak terduga (mis. "prod", "demo") tidak lolos diam-diam.
        if ($this->app->environment(['local', 'testing'])) {
            return;
        }

        $secret = (string) config('bukajalan.bff_service_secret');
        $portal = (string) config('bukajalan.portal_url');

        $problems = array_keys(array_filter([
            'APP_DEBUG harus false' => (bool) config('app.debug'),
            'LOG_LEVEL tidak boleh debug' => in_array('debug', $this->effectiveLogLevels(), true),
            'MAIL_MAILER tidak boleh log/array' => in_array(config('mail.default'), ['log', 'array'], true),
            'SESSION_SECURE_COOKIE harus true' => config('session.secure') !== true,
            'SESSION_ENCRYPT harus true' => config('session.encrypt') !== true,
            'BFF_SERVICE_SECRET minimal 32 karakter dan bukan placeholder/test' => strlen($secret) < 32
                || preg_match('/^(change-me|test-|ci-)/i', $secret) === 1,
            'BJ_PORTAL_URL harus https' => ! str_starts_with($portal, 'https://'),
            // Link undangan staf memakai APP_URL; pencabutan sesi staf memakai tabel sessions (review E07 N4).
            'APP_URL harus https' => ! str_starts_with((string) config('app.url'), 'https://'),
            'SESSION_DRIVER harus database' => config('session.driver') !== 'database',
            // Backup harian terenkripsi wajib (§16, ADR-018).
            'BJ_BACKUP_KEY harus base64 32 byte' => strlen((string) base64_decode((string) config('bukajalan.backup.key'), true)) !== 32,
        ]));

        if ($problems !== []) {
            throw new RuntimeException('Konfigurasi deployment tidak aman: '.implode('; ', $problems).'.');
        }
    }

    /**
     * Level efektif channel default; untuk driver `stack`, level setiap channel di dalamnya.
     *
     * @return list<string|null>
     */
    private function effectiveLogLevels(): array
    {
        $default = (string) config('logging.default');
        $channel = (array) config("logging.channels.{$default}", []);
        $names = ($channel['driver'] ?? null) === 'stack' ? (array) ($channel['channels'] ?? []) : [$default];

        return array_map(fn ($name) => config("logging.channels.{$name}.level"), $names);
    }
}
