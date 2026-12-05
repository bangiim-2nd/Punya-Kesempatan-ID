<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Participation\Actions\RecordAttendance;
use App\Modules\Registration\Models\Registration;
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
 * Kehadiran oleh fasilitator ter-scope (§14 Attendance, §8.3 Connect).
 * Roster hanya nama peserta terkonfirmasi di lab fasilitator — tanpa email/kontak (§9).
 * Pencatatan & stempel Connect lewat RecordAttendance (otorisasi + audit di action).
 */
class AttendanceAdminController extends Controller
{
    public const SESSION_KEY = 'online-lab';

    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        $labs = StaffScope::labs($staff, 'facilitator')->with('program:id,title')->orderBy('program_id')->orderBy('sort_order')->get();
        abort_if($labs->isEmpty(), 403, 'Bukan fasilitator.');

        $labId = $request->query('lab');
        $lab = $labs->firstWhere('id', $labId) ?? $labs->first();

        $roster = Registration::query()
            ->where('registrations.lab_id', $lab->id)
            ->where('registrations.status', Registration::CONFIRMED)
            ->where('registrations.user_id', '!=', $staff->id) // tidak mencatat kehadiran sendiri
            ->with(['user:id,name'])
            ->leftJoin('attendance', fn ($j) => $j->on('attendance.registration_id', '=', 'registrations.id')
                ->where('attendance.session_key', self::SESSION_KEY))
            ->leftJoin('passports', 'passports.registration_id', '=', 'registrations.id')
            ->orderBy('registrations.confirmed_at')
            ->get(['registrations.id', 'registrations.user_id', 'attendance.status as attendance_status', 'passports.id as passport_id']);

        $connected = DB::table('passport_stamps')
            ->join('mission_definitions', 'mission_definitions.id', '=', 'passport_stamps.mission_definition_id')
            ->whereIn('passport_stamps.passport_id', $roster->pluck('passport_id')->filter())
            ->where('mission_definitions.code', 'connect')->whereNull('passport_stamps.revoked_at')
            ->pluck('passport_stamps.passport_id')->all();

        $audit->record($staff->id, 'pii.viewed', 'lab', $lab->id, ['view' => 'attendance_roster', 'count' => $roster->count()]);

        return Inertia::render('Attendance', [
            'labs' => $labs->map(fn ($l) => ['id' => $l->id, 'title' => $l->title, 'program' => $l->program->title])->values(),
            'activeLab' => $lab->id,
            'sessionKey' => self::SESSION_KEY,
            'roster' => $roster->map(fn ($r) => [
                'registration_id' => $r->id,
                'name' => $r->user->name,
                'attendance' => $r->attendance_status ?? 'not_recorded',
                'connect' => in_array($r->passport_id, $connected, true),
            ])->values(),
        ]);
    }

    public function store(Request $request, RecordAttendance $record): RedirectResponse
    {
        $data = $request->validate([
            'registration_id' => ['required', 'string', 'size:26'],
            'status' => ['required', Rule::in(['attended', 'completed', 'absent'])],
            'confirm_connect' => ['sometimes', 'boolean'],
        ]);

        try {
            $record($request->user('staff'), $data['registration_id'], self::SESSION_KEY, $data['status'], (bool) ($data['confirm_connect'] ?? false));
        } catch (ApiException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('success', 'Kehadiran tercatat.');
    }
}
