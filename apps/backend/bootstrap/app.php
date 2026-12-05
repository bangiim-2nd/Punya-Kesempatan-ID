<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Admin\Http\Middleware\RequireStaff;
use App\Modules\Identity\Http\Middleware\VerifyBffRequest;
use App\Support\Http\ApiErrorRenderer;
use App\Support\Http\Idempotency;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->alias(['idempotency' => Idempotency::class, 'staff' => RequireStaff::class]);
        $middleware->web(append: [HandleInertiaRequests::class]);
        // Tamu yang membuka halaman admin terlindung → halaman masuk admin.
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));

        // Verifikasi BFF WAJIB berjalan sebelum guard peserta membaca X-Session-Ref.
        // Tanpa ini, prioritas bawaan menjalankan Authenticate lebih dulu.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: VerifyBffRequest::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(new ApiErrorRenderer);

        // Jangan pernah flash input sensitif ke session (§16).
        // Teks bebas & kode MFA tidak di-flash kembali ke sesi saat validasi gagal (review privacy E07 N7).
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'token', 'email', 'code',
            'issue_summary', 'proposed_action', 'note']);

        // QueryException memuat SQL + binding (bisa berisi email/token). Laporkan
        // hanya SQLSTATE + request id; jangan biarkan Laravel menulis pesan lengkap.
        $exceptions->report(function (QueryException $e) {
            Log::error('database.query_failed', [
                'sqlstate' => (string) $e->getCode(),
                'driver_code' => $e->errorInfo[1] ?? null,
                'request_id' => Context::get('request_id'),
            ]);

            return false;
        });
    })->create();
