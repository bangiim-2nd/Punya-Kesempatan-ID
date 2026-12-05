<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Opportunity\Models\Opportunity;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Opportunity Inventory (§14, §12 POST /admin/opportunities & /publish, AC10).
 * - Kurasi: content_editor (global/program) & program_manager ter-scope.
 * - Publish: hanya program_manager program tsb. (reviewer), dengan validasi sumber https,
 *   syarat, dan info biaya; `last_verified_at` diisi saat publish.
 * - Mengubah peluang yang sudah published → kembali ke in_review (perlu publish ulang).
 */
class OpportunityAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $staff = $request->user('staff');
        $programs = StaffScope::opportunityPrograms($staff)->orderBy('slug')->get(['id', 'title', 'slug']);
        abort_if($programs->isEmpty(), 403, 'Tidak ada akses kurasi peluang.');
        $publishable = StaffScope::opportunityPrograms($staff, true)->pluck('id')->all();

        $filters = $request->validate([
            'program' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(['draft', 'in_review', 'published', 'expired', 'archived'])],
        ]);
        $program = $programs->firstWhere('id', $filters['program'] ?? null) ?? $programs->first();

        $rows = Opportunity::query()->where('program_id', $program->id)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'in_review', 'draft', 'published', 'expired', 'archived')")
            ->orderBy('title')->limit(300)->get();

        return Inertia::render('Opportunities', [
            'programs' => $programs->map->only(['id', 'title'])->values(),
            'filters' => ['program' => $program->id, 'status' => $filters['status'] ?? null],
            'canPublish' => in_array($program->id, $publishable, true),
            'categories' => Opportunity::CATEGORIES,
            'rows' => $rows->map(fn (Opportunity $o) => [
                ...$o->only(['id', 'category', 'title', 'description', 'output', 'eligibility', 'cost_info', 'quota', 'location', 'source_url', 'pic', 'status']),
                'deadline' => $o->deadline?->toDateString(),
                'last_verified_at' => $o->last_verified_at?->toIso8601ZuluString(),
                'expired' => $o->deadline !== null && $o->deadline->toDateString() < now('Asia/Jakarta')->toDateString(),
            ]),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $this->validated($request);
        $program = StaffScope::opportunityPrograms($request->user('staff'))->whereKey($request->input('program_id'))->firstOrFail();

        $o = Opportunity::query()->create([...$data, 'program_id' => $program->id, 'status' => 'draft']);
        $audit->record($request->user('staff')->id, 'opportunity.created', 'opportunity', $o->id, ['status' => 'draft']);

        return back()->with('success', 'Draf peluang tersimpan.');
    }

    public function update(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $o = $this->find($request, $id);
        $o->fill($this->validated($request));
        $previous = $o->status;
        if ($o->isDirty() && $previous === 'published') {
            $o->status = 'in_review'; // perubahan isi butuh review ulang
        }
        $fields = array_keys($o->getDirty());
        $o->save();

        foreach ($fields as $field) {
            $audit->record($request->user('staff')->id, 'opportunity.updated', 'opportunity', $o->id, ['field' => $field]);
        }

        return back()->with('success', $previous === 'published' && $o->status === 'in_review'
            ? 'Perubahan tersimpan; peluang kembali ke review sebelum tayang lagi.' : 'Peluang diperbarui.');
    }

    public function transition(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $o = $this->find($request, $id);
        $to = $request->validate(['to' => ['required', Rule::in(['in_review', 'published', 'archived', 'draft'])]])['to'];

        $allowed = [
            'draft' => ['in_review', 'archived'],
            'in_review' => ['published', 'draft', 'archived'],
            'published' => ['archived'],
            'expired' => ['archived'],
            'archived' => ['draft'],
        ];
        if (! in_array($to, $allowed[$o->status] ?? [], true)) {
            throw ValidationException::withMessages(['action' => 'Perubahan status tidak diizinkan dari status saat ini.']);
        }

        if ($to === 'published') {
            StaffScope::opportunityPrograms($request->user('staff'), true)->whereKey($o->program_id)->firstOr(fn () => abort(403, 'Hanya program manager yang dapat menerbitkan.'));
            $missing = collect(['eligibility' => 'syarat', 'cost_info' => 'info biaya', 'source_url' => 'sumber'])
                ->filter(fn ($label, $f) => blank($o->{$f}))->values();
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages(['action' => 'Lengkapi '.$missing->implode(', ').' sebelum menerbitkan.']);
            }
            if ($o->deadline !== null && $o->deadline->toDateString() < now('Asia/Jakarta')->toDateString()) {
                throw ValidationException::withMessages(['action' => 'Tenggat sudah lewat; perbarui tenggat sebelum menerbitkan.']);
            }
            $o->last_verified_at = now();
        }

        $previous = $o->status;
        $o->status = $to;
        $o->save();
        $audit->record($request->user('staff')->id, 'opportunity.status_changed', 'opportunity', $o->id, ['status' => $to, 'previous_status' => $previous]);

        return back()->with('success', 'Status peluang diperbarui.');
    }

    private function find(Request $request, string $id): Opportunity
    {
        $o = Opportunity::query()->findOrFail($id);
        StaffScope::opportunityPrograms($request->user('staff'))->whereKey($o->program_id)->firstOrFail();

        return $o;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(Opportunity::CATEGORIES)],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'output' => ['nullable', 'string', 'max:240'],
            'eligibility' => ['nullable', 'string', 'max:2000'],
            'cost_info' => ['nullable', 'string', 'max:240'],
            'quota' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'location' => ['nullable', 'string', 'max:160'],
            'deadline' => ['nullable', 'date_format:Y-m-d'],
            'source_url' => ['required', 'string', 'max:255', 'regex:/^https:\/\/[^\s"\'<>]+$/'],
            'pic' => ['nullable', 'string', 'max:120'],
        ], ['source_url.regex' => 'Sumber harus URL https yang valid.']);
    }
}
