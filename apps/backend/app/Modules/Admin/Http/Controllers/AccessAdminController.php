<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Actions\AssignStaffRole;
use App\Modules\Admin\Services\StaffAuth;
use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Access & Privacy (§14): role & scope, reset MFA break-glass, jejak audit. Hanya super_admin.
 * - Pencabutan role berlaku pada request berikutnya; staf tanpa role tersisa juga dikeluarkan
 *   dari semua sesi admin. Super admin global terakhir tidak dapat dicabut.
 * - Reset MFA staf lain butuh konfirmasi kode MFA milik super admin (step-up), tidak untuk
 *   diri sendiri; sesi target dicabut. Diaudit tanpa data rahasia.
 * - Permintaan penghapusan data: menunggu kebijakan retensi (TBD, E08).
 */
class AccessAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        $assignments = RoleAssignment::query()->with('user:id,name,email')->orderBy('role')->get();
        $programs = Program::query()->with('labs:id,program_id,title')->orderBy('slug')->get(['id', 'title']);
        $scopeLabel = $programs->flatMap(fn ($p) => [$p->id => $p->title] + $p->labs->mapWithKeys(fn ($l) => [$l->id => $p->title.' — '.$l->title])->all());
        $mfaUsers = DB::table('staff_mfa')->whereNotNull('confirmed_at')->pluck('user_id')->flip();

        $action = $request->validate(['action' => ['nullable', 'string', 'max:80', 'regex:/^[a-z_.]+$/']])['action'] ?? null;
        $audit = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->when($action, fn ($q, $a) => $q->where('a.action', 'like', $a.'%'))
            ->orderByDesc('a.timestamp')->limit(150)
            ->get(['a.id', 'a.action', 'a.resource_type', 'a.resource_id', 'a.timestamp', 'a.safe_metadata', 'u.name as actor']);

        return Inertia::render('Access', [
            'assignments' => $assignments->map(fn (RoleAssignment $a) => [
                'id' => $a->id,
                'user_id' => $a->user_id,
                'name' => $a->user->name,
                'email' => StaffScope::maskEmail($a->user->email),
                'role' => $a->role,
                'scope_type' => $a->scope_type,
                'scope' => $a->scope_type === 'global' ? 'Global' : ($scopeLabel[$a->scope_id] ?? '—'),
                'mfa' => $mfaUsers->has($a->user_id),
            ])->values(),
            'programs' => $programs->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'labs' => $p->labs->map->only(['id', 'title'])->values()])->values(),
            'roles' => RoleAssignment::ROLES,
            'auditFilter' => $action,
            'audit' => $audit->map(fn ($r) => [
                'id' => $r->id, 'action' => $r->action, 'resource_type' => $r->resource_type, 'resource_id' => $r->resource_id,
                'actor' => $r->actor ?? 'Sistem/CLI',
                'at' => CarbonImmutable::parse($r->timestamp, 'UTC')->toIso8601ZuluString(),
                'metadata' => $r->safe_metadata ? json_decode($r->safe_metadata, true) : null,
            ]),
        ]);
    }

    public function assign(Request $request, AssignStaffRole $assign): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in(RoleAssignment::ROLES)],
            'scope_type' => ['required', Rule::in(['global', 'program', 'lab'])],
            'scope_id' => ['nullable', 'string', 'size:26'],
        ]);

        $result = $assign($staff, $data['email'], $data['name'], $data['role'], $data['scope_type'], $data['scope_id'] ?? null);

        return back()->with('success', match (true) {
            ! $result['created'] => 'Role tersebut sudah dimiliki.',
            $result['invited'] => 'Role diberikan; undangan atur sandi dikirim.',
            default => 'Role diberikan.',
        });
    }

    public function revoke(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);

        DB::transaction(function () use ($id, $staff, $audit) {
            $a = RoleAssignment::query()->lockForUpdate()->findOrFail($id);
            if ($a->role === 'super_admin') {
                $remaining = RoleAssignment::query()->where('role', 'super_admin')->where('id', '!=', $a->id)->lockForUpdate()->count();
                if ($remaining === 0) {
                    throw ValidationException::withMessages(['action' => 'Super admin terakhir tidak dapat dicabut.']);
                }
            }
            $a->delete();
            $audit->record($staff->id, 'role.revoked', 'role_assignment', $a->id, ['role' => $a->role, 'scope_type' => $a->scope_type]);

            if (! RoleAssignment::query()->where('user_id', $a->user_id)->exists()) {
                DB::table('sessions')->where('user_id', $a->user_id)->delete(); // keluarkan dari Admin Center
            }
        });

        return back()->with('success', 'Role dicabut.');
    }

    public function resetMfa(Request $request, string $userId, StaffAuth $auth, AuditLogger $audit): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if ($userId === $staff->id) {
            throw ValidationException::withMessages(['action' => 'Tidak dapat mereset MFA sendiri; minta super admin lain.']);
        }
        $target = User::query()->findOrFail($userId);
        abort_unless($auth->isStaff($target), 404);

        $key = 'admin-stepup:'.$staff->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }
        if (! $auth->verifyChallenge($staff, $data['code'])) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['code' => 'Kode MFA Anda tidak sesuai.']);
        }
        RateLimiter::clear($key);

        DB::transaction(function () use ($target) {
            DB::table('staff_recovery_codes')->where('user_id', $target->id)->delete();
            DB::table('staff_mfa')->where('user_id', $target->id)->delete();
            DB::table('sessions')->where('user_id', $target->id)->delete();
        });
        $audit->record($staff->id, 'staff.mfa_reset', 'user', $target->id, []);

        return back()->with('success', "MFA {$target->name} direset. Staf wajib mengaktifkan MFA lagi saat masuk.");
    }

    private function authorizeSuperAdmin(Request $request): User
    {
        $staff = $request->user('staff');
        abort_unless($staff->hasRoleScoped('super_admin', 'global'), 403, 'Hanya super admin.');

        return $staff;
    }
}
