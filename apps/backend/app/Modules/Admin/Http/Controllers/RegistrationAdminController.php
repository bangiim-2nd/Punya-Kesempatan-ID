<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar registrasi per program/lab untuk program manager ter-scope (§14).
 * Email disamarkan; ekspor terbatas & beraudit ada di Reports (E07-c).
 */
class RegistrationAdminController extends Controller
{
    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        $programs = StaffScope::programs($staff, 'program_manager')->with('labs:id,program_id,title')->orderBy('slug')->get();
        abort_if($programs->isEmpty(), 403, 'Bukan program manager.');

        $filters = $request->validate([
            'program' => ['nullable', 'string', 'size:26'],
            'lab' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(['pending_verification', 'confirmed', 'waitlisted', 'expired', 'cancelled'])],
        ]);
        $program = $programs->firstWhere('id', $filters['program'] ?? null) ?? $programs->first();

        $rows = Registration::query()
            ->where('program_id', $program->id)
            ->when($filters['lab'] ?? null, fn ($q, $lab) => $q->where('lab_id', $lab))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with(['user:id,name,email', 'lab:id,title'])
            ->orderByRaw("FIELD(status, 'confirmed', 'waitlisted', 'pending_verification', 'cancelled', 'expired')")
            ->orderBy('waitlisted_at')
            ->orderBy('created_at')
            ->limit(500)
            ->get();

        $audit->record($staff->id, 'pii.viewed', 'program', $program->id, ['view' => 'registrations', 'count' => $rows->count()]);

        return Inertia::render('Registrations', [
            'programs' => $programs->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'labs' => $p->labs->map->only(['id', 'title'])])->values(),
            'filters' => ['program' => $program->id, 'lab' => $filters['lab'] ?? null, 'status' => $filters['status'] ?? null],
            'rows' => $rows->map(fn (Registration $r) => [
                'id' => $r->id,
                'name' => $r->user->name,
                'email' => StaffScope::maskEmail($r->user->email),
                'lab' => $r->lab->title,
                'status' => $r->status,
                'created_at' => $r->created_at?->toIso8601ZuluString(),
            ]),
        ]);
    }
}
