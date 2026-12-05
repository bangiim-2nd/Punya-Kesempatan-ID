<?php

namespace App\Modules\Passport\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Passport\Actions\SelectPath;
use App\Modules\Passport\Models\MissionDefinition;
use App\Modules\Passport\Models\Passport;
use App\Modules\Passport\Models\PassportStamp;
use App\Modules\Passport\Support\PassportPaths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Digital Passport milik peserta (Blueprint §8.3, §12).
 * - Hanya owner + registrasi confirmed + paspor active; selain itu 404 (AC06).
 * - Progres = stempel aktif / 3 → 0/33/67/100. Bukan VOP, tanpa ranking (AC09).
 * - Tidak ada endpoint untuk menyetel stempel; peserta hanya memilih jalur (AC07).
 */
class PassportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = Passport::query()
            ->accessibleBy($request->user()->id)
            ->with(['registration.program:id,slug,title', 'registration.lab:id,code,title'])
            ->latest()
            ->get()
            ->map(fn (Passport $p) => [
                'id' => $p->id,
                'program_slug' => $p->registration->program->slug,
                'program_title' => $p->registration->program->title,
                'lab_title' => $p->registration->lab->title,
            ]);

        return response()->json(['data' => $rows]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->owned($request, $id))]);
    }

    public function missions(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->missionList($this->owned($request, $id))]);
    }

    public function selectPath(Request $request, string $id, SelectPath $select): JsonResponse
    {
        $passport = $this->owned($request, $id);
        $data = $request->validate([
            'selected_path' => ['required', 'string', Rule::in(PassportPaths::codes())],
        ], ['selected_path.in' => 'Pilih salah satu jalur yang tersedia.']);

        $select($passport, $data['selected_path']);

        return response()->json(['data' => $this->present($passport->fresh())]);
    }

    private function owned(Request $request, string $id): Passport
    {
        return Passport::query()->accessibleBy($request->user()->id)->whereKey($id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(Passport $passport): array
    {
        $passport->loadMissing(['registration.program:id,slug,title,starts_at', 'registration.lab:id,code,title']);
        $missions = $this->missionList($passport);
        $done = count(array_filter($missions, fn ($m) => $m['awarded']));

        return [
            'id' => $passport->id,
            'program' => [
                'slug' => $passport->registration->program->slug,
                'title' => $passport->registration->program->title,
                'starts_at' => $passport->registration->program->starts_at?->toIso8601ZuluString(),
            ],
            'registration_id' => $passport->registration_id,
            'lab' => ['code' => $passport->registration->lab->code, 'title' => $passport->registration->lab->title],
            'selected_path' => $passport->selected_path,
            'path_updated_at' => $passport->path_updated_at?->toIso8601ZuluString(),
            'progress' => [
                'stamps' => $done,
                'total' => 3,
                'percent' => (int) round($done / 3 * 100), // 0, 33, 67, 100 — metrik UI, bukan VOP
            ],
            'missions' => $missions,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function missionList(Passport $passport): array
    {
        // Cocokkan per KODE misi (lintas rule_version), bukan per id definisi (review QA P3).
        $stamps = PassportStamp::query()
            ->join('mission_definitions', 'mission_definitions.id', '=', 'passport_stamps.mission_definition_id')
            ->where('passport_stamps.passport_id', $passport->id)
            ->whereNull('passport_stamps.revoked_at')
            ->orderBy('passport_stamps.awarded_at')
            ->get(['passport_stamps.*', 'mission_definitions.code as mission_code'])
            ->keyBy('mission_code');

        $productId = Product::query()->where('slug', Product::SLUG)->value('id');

        return MissionDefinition::query()
            ->where('product_id', $productId)
            ->whereIn('code', MissionDefinition::CODES)
            ->orderByRaw("FIELD(code, 'explore', 'connect', 'start')")
            ->orderByDesc('rule_version') // versi tertinggi per kode untuk label
            ->get()
            ->unique('code')
            ->map(function (MissionDefinition $m) use ($stamps) {
                $stamp = $stamps->get($m->code);

                return [
                    'code' => $m->code,
                    'stamp_label' => $m->stamp_label,
                    'awarded' => $stamp !== null,
                    'awarded_at' => $stamp?->awarded_at->toIso8601ZuluString(),
                    // Connect hanya lewat konfirmasi fasilitator (AC07).
                    'claimable_by_participant' => $m->code !== 'connect',
                ];
            })
            ->values()
            ->all();
    }
}
