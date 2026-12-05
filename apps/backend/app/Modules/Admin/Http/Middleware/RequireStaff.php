<?php

namespace App\Modules\Admin\Http\Middleware;

use App\Modules\Admin\Services\StaffAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin Center: wajib login staf, akun aktif + punya role, dan (kecuali mode `pending-mfa`)
 * MFA sudah lolos pada sesi ini. Semua respons admin no-store + noindex.
 *
 * Pemakaian: ->middleware('staff') atau ->middleware('staff:pending-mfa').
 */
class RequireStaff
{
    public function __construct(private StaffAuth $auth) {}

    public function handle(Request $request, Closure $next, string $mode = 'full'): Response
    {
        $guard = Auth::guard('staff');
        $user = $guard->user();

        if ($user === null) {
            return redirect()->guest(route('admin.login'));
        }

        if (! $this->auth->isStaff($user)) {
            $guard->logout();
            $request->session()->invalidate();

            return redirect()->route('admin.login')->with('error', 'Akun tidak memiliki akses Admin Center.');
        }

        if ($mode === 'full' && ! $request->session()->get('staff.mfa_passed')) {
            return redirect()->route('admin.mfa');
        }

        // Batas sesi absolut (selain idle): login ulang + MFA setelah N menit (review privacy E07 N5).
        $since = $request->session()->get('staff.authenticated_at');
        if ($since === null) {
            $request->session()->put('staff.authenticated_at', $since = now()->getTimestamp());
        }
        if (now()->getTimestamp() - (int) $since > (int) config('bukajalan.admin.absolute_session_minutes', 480) * 60) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            return redirect()->route('admin.login')->with('error', 'Sesi berakhir. Silakan masuk kembali.');
        }

        // Props halaman (data peserta, secret/kode MFA) dienkripsi di history browser (M1).
        Inertia::encryptHistory();

        return $next($request);
    }
}
