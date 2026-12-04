<?php

namespace App\Modules\Opportunity\Http\Controllers;

use App\Modules\Catalog\Models\Program;
use App\Modules\Opportunity\Models\Opportunity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * GET /programs/{slug}/opportunities?category= — katalog publik (§12, AC10).
 * - Hanya program published; hanya peluang published & belum lewat tenggat.
 * - Sumber (source_url) dan syarat (eligibility, cost_info, deadline) selalu dikirim.
 * - Field internal (pic, reviewer, status) tidak diekspos.
 */
class OpportunityController extends Controller
{
    public function index(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'category' => ['sometimes', 'nullable', 'string', Rule::in(Opportunity::CATEGORIES)],
        ]);

        $program = Program::query()->publiclyVisible()->where('slug', $slug)->firstOrFail();

        $rows = Opportunity::query()
            ->with('partner:id,name,official_url,verification_status')
            ->where('program_id', $program->id)
            ->promotable()
            ->when($data['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->orderByRaw('deadline IS NULL, deadline')
            ->orderBy('title')
            ->get()
            ->map(fn (Opportunity $o) => [
                'id' => $o->id,
                'category' => $o->category,
                'title' => $o->title,
                'description' => $o->description,
                'output' => $o->output,
                'eligibility' => $o->eligibility,
                'cost_info' => $o->cost_info,
                'quota' => $o->quota,
                'location' => $o->location,
                'deadline' => $o->deadline?->toDateString(),
                'source_url' => $o->source_url,
                'last_verified_at' => $o->last_verified_at?->toIso8601ZuluString(),
                'partner' => $o->partner === null ? null : [
                    'name' => $o->partner->name,
                    'official_url' => $o->partner->official_url,
                    'verified' => $o->partner->verification_status === 'verified',
                ],
            ]);

        return response()->json(['data' => $rows]);
    }
}
