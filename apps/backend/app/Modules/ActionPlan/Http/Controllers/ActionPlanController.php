<?php

namespace App\Modules\ActionPlan\Http\Controllers;

use App\Modules\ActionPlan\Actions\SaveActionPlan;
use App\Modules\ActionPlan\Actions\SubmitProgress;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\ActionPlan\Models\Verification;
use App\Modules\Passport\Models\Passport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * My Next Step & laporan kemajuan milik peserta (§8.4, §12, AC08).
 * Semua akses lewat paspor milik user (owner + confirmed + active) → selain itu 404 (AC06).
 */
class ActionPlanController extends Controller
{
    public function index(Request $request, string $passportId): JsonResponse
    {
        $passport = $this->passport($request, $passportId);

        $plans = ActionPlan::query()
            ->where('passport_id', $passport->id)
            ->with(['progressUpdates' => fn ($q) => $q->orderByDesc('submitted_at')->orderByDesc('id'), 'progressUpdates.verifications'])
            ->orderByDesc('version')
            ->get()
            ->map(fn (ActionPlan $p) => $this->present($p));

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request, string $passportId, SaveActionPlan $save): JsonResponse
    {
        $passport = $this->passport($request, $passportId);
        $today = now()->setTimezone((string) config('bukajalan.display_timezone'))->toDateString();

        $data = $request->validate([
            'goal' => ['required', 'string', 'max:120', 'regex:/\S/'],
            'action' => ['required', 'string', 'max:240', 'regex:/\S/'],
            'barrier' => ['nullable', 'string', 'max:240'],
            // Tanggal kalender WIB; target 7 hari dianjurkan, bukan dipaksa (§8.4).
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.now()->addYear()->toDateString()],
            'support_needed' => ['nullable', 'string', 'max:240'],
        ], [
            'due_date.after_or_equal' => 'Target tanggal tidak boleh di masa lalu.',
            'due_date.before_or_equal' => 'Target tanggal maksimal satu tahun dari sekarang.',
        ]);

        $plan = $save($passport, $data);

        // Respons MINIMAL tanpa free text: route ini memakai Idempotency yang menyimpan body
        // 24 jam (review privacy E05/E06 P2). Isi rencana dibaca ulang via GET.
        return response()->json(['data' => [
            'id' => $plan->id,
            'version' => $plan->version,
            'status' => $plan->status,
            'progress_status' => $plan->progress_status,
        ]], 201);
    }

    public function progress(Request $request, string $planId, SubmitProgress $submit): JsonResponse
    {
        $plan = ActionPlan::query()
            ->whereKey($planId)
            ->whereIn('passport_id', Passport::query()->accessibleBy($request->user()->id)->select('id'))
            ->firstOrFail();

        $data = $request->validate([
            // 'verified' tidak pernah diterima dari peserta (AC08).
            'reported_status' => ['required', 'string', Rule::in(ProgressUpdate::REPORTABLE)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $update = $submit($request->user(), $plan, $data['reported_status'], $data['note'] ?? null);

        return response()->json(['data' => [
            'id' => $update->id,
            'reported_status' => $update->reported_status,
            'plan_progress_status' => $plan->fresh()->progress_status,
        ]], 201);
    }

    private function passport(Request $request, string $id): Passport
    {
        return Passport::query()->accessibleBy($request->user()->id)->whereKey($id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(ActionPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'version' => $plan->version,
            'status' => $plan->status,
            'goal' => $plan->goal,
            'barrier' => $plan->barrier,
            'action' => $plan->action,
            'due_date' => $plan->due_date?->toDateString(),
            'support_needed' => $plan->support_needed,
            'progress_status' => $plan->progress_status,
            'created_at' => $plan->created_at?->toIso8601ZuluString(),
            'updates' => $plan->progressUpdates->map(fn (ProgressUpdate $u) => [
                'id' => $u->id,
                'reported_status' => $u->reported_status,
                'note' => $u->note,
                'submitted_at' => $u->submitted_at->toIso8601ZuluString(),
                // Keputusan terbaru petugas (tanpa identitas petugas).
                'review' => $u->verifications->sortByDesc(fn (Verification $v) => $v->verified_at->format('U.u').$v->id)->first()?->only(['decision', 'reason']),
            ])->values(),
        ];
    }
}
