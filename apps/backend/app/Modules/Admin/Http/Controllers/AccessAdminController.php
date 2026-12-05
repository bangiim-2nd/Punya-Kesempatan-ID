<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Actions\AssignStaffRole;
use App\Modules\Admin\Services\StaffAuth;
use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Actions\AnonymizeUser;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Notification\Services\OutboxWriter;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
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
    /** Role yang membuka data pribadi peserta. */
    private const DATA_ROLES = ['facilitator', 'follow_up_officer', 'program_manager'];

    public const DELETION_REJECT_REASONS = [
        'identitas_tidak_terverifikasi' => 'Identitas pemohon tidak dapat diverifikasi',
        'kewajiban_hukum' => 'Ada kewajiban hukum untuk menyimpan data (dicatat terpisah)',
        'duplikat' => 'Permintaan ganda',
    ];

    public const BREAK_GLASS_REASONS = [
        'insiden_layanan' => 'Insiden layanan yang perlu ditangani langsung',
        'pengganti_petugas' => 'Menggantikan petugas yang berhalangan',
        'permintaan_audit' => 'Permintaan audit/pemeriksaan resmi',
    ];

    public function index(Request $request, AuditLogger $logger): Response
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

        // Permintaan sudah terautentikasi sesi peserta → super admin tidak perlu melihat identitas (§9).
        $deletions = DB::table('deletion_requests as d')->where('d.status', 'pending')->orderBy('d.requested_at')->limit(100)
            ->get(['d.id', 'd.requested_at', 'd.user_id'])
            ->map(fn ($d) => (object) ['id' => $d->id, 'requested_at' => $d->requested_at,
                'active_registrations' => DB::table('registrations')->where('user_id', $d->user_id)
                    ->whereIn('status', ['pending_verification', 'confirmed', 'waitlisted'])->count()]);

        $logger->record($request->user('staff')->id, 'pii.viewed', 'role_assignment', null, ['view' => 'access', 'count' => $assignments->count() + $deletions->count()]);

        return Inertia::render('Access', [
            'breakGlassReasons' => self::BREAK_GLASS_REASONS,
            'deletionRejectReasons' => self::DELETION_REJECT_REASONS,
            'deletions' => $deletions->map(fn ($d) => [
                'id' => $d->id, 'active_registrations' => $d->active_registrations,
                'requested_at' => CarbonImmutable::parse($d->requested_at, 'UTC')->toIso8601ZuluString(),
            ]),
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

    public function assign(Request $request, AssignStaffRole $assign, StaffAuth $auth, AuditLogger $audit): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in(RoleAssignment::ROLES)],
            'scope_type' => ['required', Rule::in(['global', 'program', 'lab'])],
            'scope_id' => ['nullable', 'string', 'size:26'],
            'code' => ['required', 'string', 'max:20'],
            'break_glass_reason' => ['nullable', Rule::in(array_keys(self::BREAK_GLASS_REASONS))],
        ]);

        // Memberi role ke diri sendiri yang membuka data peserta = break-glass beralasan (§9).
        $self = User::normalizeEmail($data['email']) === $staff->normalized_email;
        if ($self && in_array($data['role'], self::DATA_ROLES, true) && empty($data['break_glass_reason'])) {
            throw ValidationException::withMessages(['break_glass_reason' => 'Pilih alasan break-glass untuk memberi akses data peserta ke diri sendiri.']);
        }

        $this->stepUp($staff, $data['code'], $auth);
        $result = $assign($staff, $data['email'], $data['name'], $data['role'], $data['scope_type'], $data['scope_id'] ?? null);

        if ($self && $result['created'] && in_array($data['role'], self::DATA_ROLES, true)) {
            $audit->record($staff->id, 'role.break_glass', 'role_assignment', $result['assignment']->id, [
                'role' => $data['role'], 'scope_type' => $data['scope_type'], 'reason_code' => $data['break_glass_reason'],
            ]);
        }

        return back()->with('success', match (true) {
            ! $result['created'] => 'Role tersebut sudah dimiliki.',
            $result['invited'] => 'Role diberikan; undangan atur sandi dikirim.',
            default => 'Role diberikan.',
        });
    }

    public function revoke(Request $request, string $id, AuditLogger $audit, StaffAuth $auth): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $this->stepUp($staff, $request->validate(['code' => ['required', 'string', 'max:20']])['code'], $auth);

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

    public function resetMfa(Request $request, string $userId, StaffAuth $auth, AuditLogger $audit, OutboxWriter $outbox, SessionManager $sessions): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if ($userId === $staff->id) {
            throw ValidationException::withMessages(['action' => 'Tidak dapat mereset MFA sendiri; minta super admin lain.']);
        }
        $target = User::query()->findOrFail($userId);
        abort_unless($auth->isStaff($target), 404);

        $this->stepUp($staff, $data['code'], $auth);

        // Anti-TOFU: sandi juga dikosongkan → staf harus membuktikan kepemilikan email lewat
        // undangan sebelum dapat mendaftarkan authenticator baru (review privacy E07 M5).
        DB::transaction(function () use ($target, $sessions) {
            DB::table('staff_recovery_codes')->where('user_id', $target->id)->delete();
            DB::table('staff_mfa')->where('user_id', $target->id)->delete();
            DB::table('sessions')->where('user_id', $target->id)->delete();
            $target->forceFill(['password' => null])->save();
            $sessions->revokeAllFor($target);
        });
        RateLimiter::clear(AdminAuthController::mfaDayKey($target));
        $outbox->enqueue($target, 'staff.invite', 'staff.invite:'.$target->id.':'.Str::ulid());
        $audit->record($staff->id, 'staff.mfa_reset', 'user', $target->id, []);

        return back()->with('success', "MFA {$target->name} direset. Undangan atur sandi dikirim; MFA wajib diaktifkan ulang.");
    }

    /** Proses permintaan penghapusan: anonimisasi (step-up MFA; tidak dapat dibatalkan). */
    public function processDeletion(Request $request, string $id, StaffAuth $auth, AnonymizeUser $anonymize): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $this->stepUp($staff, $request->validate(['code' => ['required', 'string', 'max:20']])['code'], $auth);

        $req = DB::table('deletion_requests')->where('id', $id)->where('status', 'pending')->first() ?? abort(404);
        $user = User::query()->findOrFail($req->user_id);

        try {
            $anonymize($staff, $user, $id); // permintaan ditandai completed dalam transaksi yang sama
        } catch (ApiException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('success', 'Data peserta dianonimkan. Agregat laporan tetap utuh tanpa identitas.');
    }

    public function rejectDeletion(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $staff = $this->authorizeSuperAdmin($request);
        $data = $request->validate(['reason_code' => ['required', Rule::in(array_keys(self::DELETION_REJECT_REASONS))]]);

        $updated = DB::table('deletion_requests')->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'processed_at' => now(), 'processed_by' => $staff->id, 'reason_code' => $data['reason_code']]);
        abort_if($updated === 0, 404);
        $audit->record($staff->id, 'deletion.rejected', 'deletion_request', $id, ['reason_code' => $data['reason_code']]);

        return back()->with('success', 'Permintaan ditolak dan tercatat.');
    }

    /** Step-up: konfirmasi kode MFA (TOTP/pemulihan) milik super admin untuk aksi berisiko tinggi. */
    private function stepUp(User $staff, string $code, StaffAuth $auth): void
    {
        $key = 'admin-stepup:'.$staff->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }
        if (! $auth->verifyChallenge($staff, $code)) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['code' => 'Kode MFA Anda tidak sesuai.']);
        }
        RateLimiter::clear($key);
    }

    private function authorizeSuperAdmin(Request $request): User
    {
        $staff = $request->user('staff');
        abort_unless($staff->hasRoleScoped('super_admin', 'global'), 403, 'Hanya super admin.');

        return $staff;
    }
}
