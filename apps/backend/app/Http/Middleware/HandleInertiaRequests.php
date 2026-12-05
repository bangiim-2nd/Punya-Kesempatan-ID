<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia untuk Admin Center (Blueprint §14). Hanya data minimum yang dibagikan ke
 * semua halaman: nama staf & role ter-scope — bukan email, bukan data peserta.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'admin';

    public function share(Request $request): array
    {
        $staff = $request->user('staff');

        return [
            ...parent::share($request),
            'staff' => $staff === null ? null : [
                'name' => $staff->name,
                // Role/scope baru dibagikan setelah MFA lolos (review privacy E07 N8).
                'roles' => ! $request->session()->get('staff.mfa_passed') ? [] : $staff->roleAssignments()->get(['role', 'scope_type'])
                    ->map(fn ($r) => ['role' => $r->role, 'scope_type' => $r->scope_type])
                    ->all(),
                'mfa_passed' => (bool) $request->session()->get('staff.mfa_passed'),
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
