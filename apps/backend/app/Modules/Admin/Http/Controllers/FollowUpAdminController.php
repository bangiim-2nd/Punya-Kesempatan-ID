<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Lab;
use App\Modules\FollowUp\Models\FollowUp;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Follow-up D+7/30/90 untuk petugas tindak lanjut ter-scope (§14 "D+7/30/90, hambatan, PIC dan
 * tenggat", AC11). Tenggat = jadwal checkpoint dari tanggal kegiatan (WIB) — tidak diubah manual.
 * Ditampilkan: nama, lab, status checkpoint & rencana, hambatan dari rencana aktif, status
 * persetujuan kontak. TIDAK ada email/kontak; tampilan diaudit (pii.viewed).
 */
class FollowUpAdminController extends Controller
{
    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        $labIds = StaffScope::labs($staff, 'follow_up_officer')->pluck('id');
        abort_if($labIds->isEmpty(), 403, 'Bukan petugas tindak lanjut.');

        $filters = $request->validate([
            'checkpoint' => ['nullable', Rule::in(['7', '30', '90'])],
            'status' => ['nullable', Rule::in(['overdue', 'scheduled', 'responded', 'skipped', 'opted_out'])],
            'mine' => ['nullable', 'boolean'],
        ]);

        $rows = DB::table('follow_ups as f')
            ->join('passports as p', 'p.id', '=', 'f.passport_id')
            ->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')
            ->join('labs', 'labs.id', '=', 'r.lab_id')
            ->leftJoin('users as pic', 'pic.id', '=', 'f.assigned_to')
            ->leftJoin('action_plans as ap', fn ($j) => $j->on('ap.passport_id', '=', 'p.id')->where('ap.status', 'active'))
            ->whereIn('r.lab_id', $labIds)
            ->where('p.status', 'active')
            ->when($filters['checkpoint'] ?? null, fn ($q, $c) => $q->where('f.checkpoint_days', (int) $c))
            ->when($filters['status'] ?? null, fn ($q, $s) => $s === 'overdue'
                ? $q->where('f.status', 'scheduled')->where('f.due_at', '<', now())
                : $q->where('f.status', $s))
            ->when($filters['mine'] ?? false, fn ($q) => $q->where('f.assigned_to', $staff->id))
            ->orderByRaw("FIELD(f.status, 'scheduled', 'responded', 'skipped', 'opted_out')")
            ->orderBy('f.due_at')
            ->limit(300)
            ->get(['f.id', 'f.checkpoint_days', 'f.due_at', 'f.status', 'f.completed_at', 'f.assigned_to', 'r.user_id', 'r.lab_id',
                'u.name', 'labs.title as lab', 'pic.name as pic', 'ap.progress_status', 'ap.barrier', 'ap.version']);

        $consented = DB::table('consents')->whereIn('user_id', $rows->pluck('user_id')->unique())
            ->where('purpose', 'follow_up')->whereNull('withdrawn_at')->pluck('user_id')->flip();

        $audit->record($staff->id, 'pii.viewed', 'follow_up', null, ['view' => 'follow_ups', 'count' => $rows->count()]);

        return Inertia::render('FollowUps', [
            'filters' => ['checkpoint' => $filters['checkpoint'] ?? null, 'status' => $filters['status'] ?? null, 'mine' => (bool) ($filters['mine'] ?? false)],
            'officers' => $this->officers($labIds->all()),
            'summary' => $this->summary($labIds->all()),
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'lab' => $r->lab,
                'lab_id' => $r->lab_id,
                'checkpoint' => (int) $r->checkpoint_days,
                'due_at' => CarbonImmutable::parse($r->due_at, 'UTC')->toIso8601ZuluString(),
                'status' => $r->status === 'scheduled' && CarbonImmutable::parse($r->due_at, 'UTC')->isPast() ? 'overdue' : $r->status,
                // Hambatan (teks bebas) hanya untuk peserta yang masih bersedia ditindaklanjuti (data minimal).
                'plan' => $r->version ? ['version' => (int) $r->version, 'progress_status' => $r->progress_status,
                    'barrier' => $r->status !== 'opted_out' && $consented->has($r->user_id) ? $r->barrier : null] : null,
                'contact_consent' => $consented->has($r->user_id),
                'pic' => $r->pic,
                'pic_id' => $r->assigned_to,
            ])->values(),
        ]);
    }

    public function assign(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $staff = $request->user('staff');
        $data = $request->validate(['assigned_to' => ['nullable', 'string', 'size:26']]);

        $followUp = FollowUp::query()->findOrFail($id);
        if ($followUp->status !== 'scheduled' || DB::table('passports')->where('id', $followUp->passport_id)->value('status') !== 'active') {
            return back()->withErrors(['action' => 'PIC hanya untuk checkpoint yang masih terjadwal.']);
        }
        $lab = Lab::query()->findOrFail(DB::table('passports')->join('registrations', 'registrations.id', '=', 'passports.registration_id')
            ->where('passports.id', $followUp->passport_id)->value('registrations.lab_id'));
        abort_unless($staff->hasRoleForLab('follow_up_officer', $lab), 404);

        if ($data['assigned_to'] !== null) {
            $pic = User::query()->find($data['assigned_to']);
            if ($pic === null || ! $pic->hasRoleForLab('follow_up_officer', $lab)) {
                return back()->withErrors(['action' => 'PIC harus petugas tindak lanjut yang ber-scope pada lab ini.']);
            }
        }

        $followUp->forceFill(['assigned_to' => $data['assigned_to']])->save();
        $audit->record($staff->id, 'follow_up.assigned', 'follow_up', $followUp->id, ['checkpoint' => $followUp->checkpoint_days, 'status' => $data['assigned_to'] ? 'assigned' : 'unassigned']);

        return back()->with('success', $data['assigned_to'] ? 'PIC ditetapkan.' : 'PIC dilepas.');
    }

    /** Petugas tindak lanjut yang dapat menjadi PIC pada lab dalam scope (nama saja). */
    private function officers(array $labIds): array
    {
        $programIds = Lab::query()->whereIn('id', $labIds)->pluck('program_id')->unique()->all();

        return User::query()
            ->whereHas('roleAssignments', fn ($q) => $q->where('role', 'follow_up_officer')
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('scope_type', 'lab')->whereIn('scope_id', $labIds ?: ['-']))
                    ->orWhere(fn ($q) => $q->where('scope_type', 'program')->whereIn('scope_id', $programIds ?: ['-']))))
            ->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all();
    }

    /** Ringkasan operasional per checkpoint (jumlah; bukan laporan publikasi). */
    private function summary(array $labIds): array
    {
        $base = DB::table('follow_ups as f')->join('passports as p', 'p.id', '=', 'f.passport_id')
            ->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->whereIn('r.lab_id', $labIds ?: ['-'])->where('p.status', 'active');

        return collect([7, 30, 90])->map(fn (int $d) => [
            'checkpoint' => $d,
            'scheduled' => (clone $base)->where('f.checkpoint_days', $d)->where('f.status', 'scheduled')->where('f.due_at', '>=', now())->count(),
            'overdue' => (clone $base)->where('f.checkpoint_days', $d)->where('f.status', 'scheduled')->where('f.due_at', '<', now())->count(),
            'responded' => (clone $base)->where('f.checkpoint_days', $d)->where('f.status', 'responded')->count(),
            'skipped' => (clone $base)->where('f.checkpoint_days', $d)->whereIn('f.status', ['skipped', 'opted_out'])->count(),
        ])->all();
    }
}
