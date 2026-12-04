<?php

namespace App\Modules\FollowUp\Http\Controllers;

use App\Modules\FollowUp\Actions\RespondFollowUp;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Passport\Models\Passport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Checkpoint tindak lanjut milik peserta (§8.4, §12, AC11). Owner saja → selain itu 404. */
class FollowUpController extends Controller
{
    public function index(Request $request, string $passportId): JsonResponse
    {
        $passport = Passport::query()->accessibleBy($request->user()->id)->whereKey($passportId)->firstOrFail();

        $rows = FollowUp::query()->where('passport_id', $passport->id)->orderBy('checkpoint_days')->get()
            ->map(fn (FollowUp $f) => [
                'id' => $f->id,
                'checkpoint_days' => $f->checkpoint_days,
                'due_at' => $f->due_at->toIso8601ZuluString(),
                'status' => $f->status,
                'is_due' => ! $f->due_at->isFuture(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function respond(Request $request, string $followUpId, RespondFollowUp $respond): JsonResponse
    {
        $followUp = FollowUp::query()
            ->whereKey($followUpId)
            ->whereIn('passport_id', Passport::query()->accessibleBy($request->user()->id)->select('id'))
            ->firstOrFail();

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['in_progress', 'blocked', 'self_reported_done', 'skip'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $respond($request->user(), $followUp, $data['status'], $data['note'] ?? null);

        return response()->json(['data' => ['id' => $result->id, 'status' => $result->status]]);
    }
}
