<?php

namespace App\Modules\Admin\Http\Middleware;

use App\Modules\Admin\Services\StaffAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
