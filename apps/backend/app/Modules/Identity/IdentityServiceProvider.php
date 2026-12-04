<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Http\Middleware\VerifyBffRequest;
use App\Modules\Identity\LoginMethods\EmailLinkLoginMethod;
use App\Modules\Identity\LoginMethods\PasswordLoginMethod;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Identity\Support\ClientIp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class IdentityServiceProvider extends ServiceProvider
{
    public const LOGIN_METHODS = [
        'email_link' => EmailLinkLoginMethod::class,
        'password' => PasswordLoginMethod::class,
    ];

    public function register(): void
    {
        // Driver login dibaca dari config SETIAP resolve (bukan singleton) agar
        // perubahan config di test/konfigurasi ulang langsung berlaku.
        $this->app->bind(LoginMethod::class, function ($app) {
            $name = (string) config('bukajalan.login_method');
            $class = self::LOGIN_METHODS[$name]
                ?? throw new InvalidArgumentException("BJ_LOGIN_METHOD tidak dikenal: {$name}");

            return $app->make($class);
        });
    }

    public function boot(): void
    {
        // Fail-fast: nilai login_method yang salah menghentikan boot, bukan gagal diam-diam saat login.
        if (! array_key_exists((string) config('bukajalan.login_method'), self::LOGIN_METHODS)) {
            throw new InvalidArgumentException('BJ_LOGIN_METHOD harus salah satu dari: '.implode(', ', array_keys(self::LOGIN_METHODS)));
        }

        // Guard peserta: sesi opaque dari BFF. Hanya dibaca pada request yang lolos VerifyBffRequest.
        Auth::viaRequest('bj-session', function (Request $request) {
            if ($request->attributes->get(VerifyBffRequest::ATTRIBUTE) !== true) {
                return null;
            }

            return $this->app->make(SessionManager::class)->resolve($request->headers->get('X-Session-Ref'));
        });

        // Kunci = IP klien asli (diteruskan BFF), bukan IP server BFF — lihat ClientIp.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by('auth:'.ClientIp::of($request)));
        RateLimiter::for('auth-verify', fn (Request $request) => Limit::perMinute(10)->by('verify:'.ClientIp::of($request)));
    }
}
