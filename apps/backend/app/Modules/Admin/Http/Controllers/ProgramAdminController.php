<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Registration\Actions\PromoteWaitlist;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Program & Lab untuk program manager ter-scope (§14).
 * - Status program, jendela pendaftaran, kapasitas & status lab.
 * - Kapasitas naik / lab dibuka → PromoteWaitlist (FIFO, kuota atomik).
 * - Link Zoom: hanya https, disimpan terenkripsi, dirilis eksplisit (AC05).
 * - Semua perubahan diaudit (nilai sensitif seperti link Zoom tidak dicatat).
 */
class ProgramAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $programs = StaffScope::programs($request->user('staff'), 'program_manager')
            ->with(['labs', 'agendaItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('starts_at')])->orderBy('slug')->get();
        abort_if($programs->isEmpty(), 403, 'Bukan program manager.');

        $counts = Registration::query()->whereIn('program_id', $programs->pluck('id'))
            ->select('lab_id', 'status', DB::raw('COUNT(*) as n'))->groupBy('lab_id', 'status')->get()
            ->groupBy('lab_id');

        return Inertia::render('Programs', [
            'programs' => $programs->map(fn (Program $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'title' => $p->title,
                'status' => $p->status,
                'is_demo' => (bool) $p->is_demo,
                'starts_at' => $p->starts_at?->toIso8601ZuluString(),
                'registration_opens_at' => $p->registration_opens_at?->toIso8601ZuluString(),
                'registration_closes_at' => $p->registration_closes_at?->toIso8601ZuluString(),
                'registration_state' => $p->registrationState(),
                'joining_info_set' => filled($p->joining_info),
                'joining_info_released_at' => $p->joining_info_released_at?->toIso8601ZuluString(),
                'agenda' => $p->agendaItems->map(fn ($a) => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'description' => $a->description,
                    'starts_at' => $a->starts_at?->toIso8601ZuluString(),
                    'duration_minutes' => $a->duration_minutes,
                    'confirmation_status' => $a->confirmation_status,
                    'sort_order' => $a->sort_order,
                ])->values(),
                'labs' => $p->labs->sortBy('sort_order')->values()->map(fn (Lab $l) => [
                    'id' => $l->id,
                    'title' => $l->title,
                    'status' => $l->status,
                    'capacity' => $l->capacity,
                    'counts' => collect($counts->get($l->id, []))->mapWithKeys(fn ($c) => [$c->status => (int) $c->n]),
                ]),
            ])->values(),
        ]);
    }

    public function updateProgram(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $program = $this->program($request, $id);
        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'published', 'closed', 'archived'])],
            'registration_opens_at' => ['nullable', 'date'],
            'registration_closes_at' => ['nullable', 'date', 'after:registration_opens_at'],
            'joining_info' => ['nullable', 'string', 'max:500', 'regex:/^https:\/\/[^\s"\'<>]+$/'],
            'release_joining_info' => ['sometimes', 'boolean'],
        ], ['joining_info.regex' => 'Link Zoom harus berupa URL https yang valid.']);

        $program->forceFill([
            'status' => $data['status'],
            'registration_opens_at' => self::wib($data['registration_opens_at'] ?? null),
            'registration_closes_at' => self::wib($data['registration_closes_at'] ?? null),
        ]);
        if (array_key_exists('joining_info', $data) && $data['joining_info'] !== null) {
            $program->joining_info = $data['joining_info'];
        }
        // Rilis hanya berubah bila diminta eksplisit (field dikirim), bukan diam-diam saat field absen.
        if (array_key_exists('release_joining_info', $data)) {
            $program->joining_info_released_at = $data['release_joining_info'] && filled($program->joining_info)
                ? ($program->joining_info_released_at ?? now()) : null;
        }
        $dirty = array_keys($program->getDirty());
        $program->save();

        foreach ($dirty as $field) {
            $audit->record($request->user('staff')->id, 'program.updated', 'program', $program->id, ['field' => $field]);
        }

        return back()->with('success', 'Program diperbarui.');
    }

    public function updateLab(Request $request, string $id, AuditLogger $audit, PromoteWaitlist $promote): RedirectResponse
    {
        $lab = Lab::query()->findOrFail($id);
        $this->program($request, $lab->program_id); // scope check

        $data = $request->validate([
            'capacity' => ['required', 'integer', 'min:0', 'max:10000'],
            'status' => ['required', Rule::in(['draft', 'open', 'full', 'closed'])],
        ]);

        DB::transaction(function () use ($lab, $data) {
            $locked = Lab::query()->whereKey($lab->id)->lockForUpdate()->firstOrFail();
            $confirmed = Registration::query()->where('lab_id', $locked->id)->where('status', 'confirmed')->lockForUpdate()->count();
            if ($data['capacity'] < $confirmed) {
                throw ValidationException::withMessages(['capacity' => "Kapasitas tidak boleh di bawah jumlah peserta terkonfirmasi ({$confirmed})."]);
            }
            $locked->forceFill(['capacity' => $data['capacity'], 'status' => $data['status']])->save();
        });

        // Promosi hanya untuk program yang tayang (konsisten dengan ConfirmRegistration).
        $program = Program::query()->find($lab->program_id);
        $promoted = $data['status'] === 'open' && $program?->status === 'published' ? $promote($lab->id) : 0;

        $audit->record($request->user('staff')->id, 'lab.updated', 'lab', $lab->id, [
            'capacity' => $data['capacity'], 'status' => $data['status'], 'count' => $promoted,
        ]);

        return back()->with('success', $promoted > 0 ? "Lab diperbarui; {$promoted} peserta daftar tunggu dikonfirmasi." : 'Lab diperbarui.');
    }

    /** Input datetime-local dibaca sebagai WIB (Asia/Jakarta), disimpan UTC. */
    private static function wib(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, 'Asia/Jakarta')->utc();
    }

    private function program(Request $request, string $id): Program
    {
        return StaffScope::programs($request->user('staff'), 'program_manager')->whereKey($id)->firstOrFail();
    }
}
