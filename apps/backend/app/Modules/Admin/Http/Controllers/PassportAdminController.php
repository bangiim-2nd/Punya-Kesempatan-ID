<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Passport\Actions\RevokeStamp;
use App\Modules\Passport\Support\PassportPaths;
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
 * Passport & Progress untuk program manager ter-scope (§14): status stempel & rencana per
 * peserta. Tidak ada aksi "beri stempel" (AC07) — hanya pencabutan beralasan lewat RevokeStamp
 * (audit stamp.revoked). Tanpa email/kontak; tampilan diaudit.
 */
class PassportAdminController extends Controller
{
    public const REASON_LABELS = [
        'issued_in_error' => 'Terbit karena kesalahan',
        'activity_not_valid' => 'Aktivitas tidak sah',
        'duplicate_account' => 'Akun ganda',
        'participant_request' => 'Atas permintaan peserta',
    ];

    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        $programs = StaffScope::programs($staff, 'program_manager')->with('labs:id,program_id,title')->orderBy('slug')->get();
        abort_if($programs->isEmpty(), 403, 'Bukan program manager.');

        $filters = $request->validate([
            'program' => ['nullable', 'string', 'size:26'],
            'lab' => ['nullable', 'string', 'size:26'],
            'stamp' => ['nullable', Rule::in(['explore', 'connect', 'start', 'none'])],
        ]);
        $program = $programs->firstWhere('id', $filters['program'] ?? null) ?? $programs->first();

        $passports = DB::table('passports as p')
            ->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')
            ->join('labs', 'labs.id', '=', 'r.lab_id')
            ->leftJoin('action_plans as ap', fn ($j) => $j->on('ap.passport_id', '=', 'p.id')->where('ap.status', 'active'))
            ->where('r.program_id', $program->id)
            ->where('p.status', 'active')
            ->when($filters['lab'] ?? null, fn ($q, $lab) => $q->where('r.lab_id', $lab))
            ->orderBy('u.name')
            ->limit(500)
            ->get(['p.id', 'p.selected_path', 'u.name', 'labs.title as lab', 'ap.version', 'ap.progress_status']);

        $stamps = DB::table('passport_stamps as s')
            ->join('mission_definitions as m', 'm.id', '=', 's.mission_definition_id')
            ->whereIn('s.passport_id', $passports->pluck('id'))
            ->get(['s.id', 's.passport_id', 'm.code', 's.awarded_at', 's.revoked_at', 's.reason'])
            ->groupBy('passport_id');

        $rows = $passports->map(function ($p) use ($stamps) {
            $own = collect($stamps->get($p->id, []))->keyBy('code');

            return [
                'id' => $p->id,
                'name' => $p->name,
                'lab' => $p->lab,
                'path' => $p->selected_path ? (PassportPaths::LABELS[$p->selected_path] ?? $p->selected_path) : null,
                'plan' => $p->version ? ['version' => (int) $p->version, 'progress_status' => $p->progress_status] : null,
                'stamps' => collect(['explore', 'connect', 'start'])->map(fn ($code) => [
                    'code' => $code,
                    'id' => $own->get($code)?->id,
                    'awarded_at' => ($s = $own->get($code)) ? CarbonImmutable::parse($s->awarded_at, 'UTC')->toIso8601ZuluString() : null,
                    'revoked' => $own->get($code)?->revoked_at !== null,
                    'reason' => $own->get($code)?->reason,
                ])->all(),
            ];
        });

        if ($stamp = $filters['stamp'] ?? null) {
            $rows = $rows->filter(fn ($r) => $stamp === 'none'
                ? collect($r['stamps'])->every(fn ($s) => $s['awarded_at'] === null || $s['revoked'])
                : collect($r['stamps'])->contains(fn ($s) => $s['code'] === $stamp && $s['awarded_at'] !== null && ! $s['revoked']));
        }

        $audit->record($staff->id, 'pii.viewed', 'program', $program->id, ['view' => 'passports', 'count' => $rows->count()]);

        return Inertia::render('Passports', [
            'programs' => $programs->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'labs' => $p->labs->map->only(['id', 'title'])])->values(),
            'filters' => ['program' => $program->id, 'lab' => $filters['lab'] ?? null, 'stamp' => $filters['stamp'] ?? null],
            'reasons' => self::REASON_LABELS,
            'rows' => $rows->values(),
        ]);
    }

    public function revoke(Request $request, string $stampId, RevokeStamp $revoke): RedirectResponse
    {
        $data = $request->validate(['reason_code' => ['required', Rule::in(RevokeStamp::REASONS)]]);
        // RevokeStamp memeriksa scope program manager (AuthorizationException → 403) & mengaudit.
        $revoke($request->user('staff'), $stampId, $data['reason_code']);

        return back()->with('success', 'Stempel dicabut dan tercatat di jejak audit.');
    }
}
