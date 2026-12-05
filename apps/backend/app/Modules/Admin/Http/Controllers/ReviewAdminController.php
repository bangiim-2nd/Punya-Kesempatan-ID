<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\ActionPlan\Actions\ReviewProgress;
use App\Modules\Admin\Support\StaffScope;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Antrean review petugas tindak lanjut ter-scope (§8.4, AC08, AC13).
 * - Hanya laporan "selesai" TERBARU pada rencana aktif yang belum diputuskan.
 * - Keputusan memakai kode alasan terstruktur + catatan singkat opsional (review privacy
 *   E05/E06 MINOR 1) — catatan tampil ke peserta, jangan memuat data pribadi.
 */
class ReviewAdminController extends Controller
{
    public const REASONS = [
        'bukti_kurang' => 'Bukti/keterangan belum cukup',
        'perlu_klarifikasi' => 'Perlu klarifikasi langkah yang dilakukan',
        'belum_sesuai_rencana' => 'Belum sesuai rencana yang disimpan',
    ];

    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        $labIds = StaffScope::labs($staff, 'follow_up_officer')->pluck('id');
        abort_if($labIds->isEmpty(), 403, 'Bukan petugas tindak lanjut.');

        // Laporan terbaru per rencana aktif, berstatus selesai, belum ada keputusan sesudahnya.
        $latestPerPlan = DB::table('progress_updates as pu')
            ->select('pu.action_plan_id', DB::raw('MAX(pu.submitted_at) as latest_at'))
            ->groupBy('pu.action_plan_id');

        $rows = DB::table('progress_updates as pu')
            ->joinSub($latestPerPlan, 'l', fn ($j) => $j->on('l.action_plan_id', '=', 'pu.action_plan_id')->on('l.latest_at', '=', 'pu.submitted_at'))
            ->join('action_plans as ap', 'ap.id', '=', 'pu.action_plan_id')
            ->join('passports as p', 'p.id', '=', 'ap.passport_id')
            ->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')
            ->join('labs', 'labs.id', '=', 'r.lab_id')
            ->whereIn('r.lab_id', $labIds)
            ->where('ap.status', 'active')
            ->where('ap.progress_status', 'self_reported_done')
            ->where('pu.reported_status', 'self_reported_done')
            ->where('p.status', 'active')
            ->orderBy('pu.submitted_at')
            ->limit(100)
            ->get(['pu.id', 'pu.note', 'pu.submitted_at', 'ap.goal', 'ap.action', 'ap.version', 'u.name', 'labs.title as lab']);

        $audit->record($staff->id, 'pii.viewed', 'progress_update', null, ['view' => 'review_queue', 'count' => $rows->count()]);

        return Inertia::render('Review', [
            'queue' => $rows->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'lab' => $r->lab, 'goal' => $r->goal, 'action' => $r->action,
                'version' => $r->version, 'note' => $r->note, 'submitted_at' => $r->submitted_at,
            ]),
            'reasons' => self::REASONS,
        ]);
    }

    public function decide(Request $request, ReviewProgress $review): RedirectResponse
    {
        $data = $request->validate([
            'progress_update_id' => ['required', 'string', 'size:26'],
            'decision' => ['required', Rule::in(['verified', 'needs_revision', 'revoked'])],
            'reason_code' => ['required_unless:decision,verified', 'nullable', Rule::in(array_keys(self::REASONS))],
            'note' => ['nullable', 'string', 'max:240'],
        ]);

        $reason = $data['decision'] === 'verified' ? null
            : trim(self::REASONS[$data['reason_code']].(filled($data['note'] ?? null) ? ' — '.$data['note'] : ''));

        try {
            $review($request->user('staff'), $data['progress_update_id'], $data['decision'], $reason);
        } catch (ApiException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('success', $data['decision'] === 'verified' ? 'Laporan diverifikasi.' : 'Keputusan tersimpan.');
    }
}
