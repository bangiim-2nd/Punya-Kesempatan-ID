<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Lab;
use App\Support\Audit\AuditLogger;
use App\Support\Privacy\IdentifierDetector;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Issue & Action Log (§14, §10 issue_logs). Ringkasan isu & tindakan tanpa detail identitas:
 * email/nomor HP/nomor identitas ditolak server-side. PIC = staf ber-scope pada program tsb.
 * Audit tidak memuat teks isu.
 */
class IssueAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $programs = StaffScope::issuePrograms($request->user('staff'))->orderBy('slug')->get(['id', 'title']);
        abort_if($programs->isEmpty(), 403, 'Tidak ada akses Issue Log.');

        $filters = $request->validate([
            'program' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(['open', 'in_progress', 'done'])],
        ]);
        $program = $programs->firstWhere('id', $filters['program'] ?? null) ?? $programs->first();

        $rows = DB::table('issue_logs as i')->leftJoin('users as u', 'u.id', '=', 'i.owner_id')
            ->where('i.program_id', $program->id)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('i.status', $s))
            ->orderByRaw("FIELD(i.status, 'open', 'in_progress', 'done')")->orderByRaw('i.due_at IS NULL, i.due_at')
            ->limit(300)
            ->get(['i.id', 'i.issue_summary', 'i.proposed_action', 'i.owner_id', 'u.name as owner', 'i.due_at', 'i.status']);

        return Inertia::render('Issues', [
            'programs' => $programs->map->only(['id', 'title'])->values(),
            'filters' => ['program' => $program->id, 'status' => $filters['status'] ?? null],
            'owners' => $this->owners($program->id),
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id, 'issue_summary' => $r->issue_summary, 'proposed_action' => $r->proposed_action,
                'owner_id' => $r->owner_id, 'owner' => $r->owner, 'status' => $r->status,
                'due_at' => $r->due_at ? CarbonImmutable::parse($r->due_at, 'UTC')->toIso8601ZuluString() : null,
            ]),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $program = StaffScope::issuePrograms($request->user('staff'))->whereKey($request->input('program_id'))->firstOrFail();
        $data = $this->validated($request, $program->id);

        $id = strtolower((string) Str::ulid());
        DB::table('issue_logs')->insert([...$data, 'id' => $id, 'program_id' => $program->id, 'status' => 'open']);
        $audit->record($request->user('staff')->id, 'issue.created', 'issue_log', $id, ['status' => 'open']);

        return back()->with('success', 'Isu tercatat.');
    }

    public function update(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $issue = DB::table('issue_logs')->where('id', $id)->first() ?? abort(404);
        StaffScope::issuePrograms($request->user('staff'))->whereKey($issue->program_id)->firstOrFail();

        $data = $this->validated($request, $issue->program_id) + $request->validate(['status' => ['required', Rule::in(['open', 'in_progress', 'done'])]]);
        DB::table('issue_logs')->where('id', $id)->update($data);
        $audit->record($request->user('staff')->id, 'issue.updated', 'issue_log', $id, ['status' => $data['status'], 'previous_status' => $issue->status]);

        return back()->with('success', 'Isu diperbarui.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $programId): array
    {
        $data = $request->validate([
            'issue_summary' => ['required', 'string', 'max:500', IdentifierDetector::rule()],
            'proposed_action' => ['nullable', 'string', 'max:500', IdentifierDetector::rule()],
            'owner_id' => ['nullable', 'string', 'size:26', Rule::in(collect($this->owners($programId))->pluck('id')->all())],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ], ['owner_id.in' => 'PIC harus staf yang ber-scope pada program ini.']);

        return [
            'issue_summary' => $data['issue_summary'],
            'proposed_action' => $data['proposed_action'] ?? null,
            'owner_id' => $data['owner_id'] ?? null,
            'due_at' => isset($data['due_date']) ? CarbonImmutable::parse($data['due_date'], 'Asia/Jakarta')->endOfDay()->utc() : null,
        ];
    }

    /** Staf ber-scope pada program (langsung atau via lab) — nama saja, tanpa email. */
    private function owners(string $programId): array
    {
        $labIds = Lab::query()->where('program_id', $programId)->pluck('id')->all();

        return User::query()
            ->whereHas('roleAssignments', fn ($q) => $q->whereIn('role', ['program_manager', 'follow_up_officer', 'facilitator'])
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('scope_type', 'program')->where('scope_id', $programId))
                    ->orWhere(fn ($q) => $q->where('scope_type', 'lab')->whereIn('scope_id', $labIds ?: ['-']))))
            ->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all();
    }
}
