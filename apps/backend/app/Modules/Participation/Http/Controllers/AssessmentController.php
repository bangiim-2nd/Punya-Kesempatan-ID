<?php

namespace App\Modules\Participation\Http\Controllers;

use App\Modules\Participation\Models\Assessment;
use App\Modules\Participation\Support\CheckInSchema;
use App\Modules\Registration\Models\Registration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Opportunity Check-In milik peserta (§12 POST /me/registrations/{id}/assessments, sukarela).
 * - Hanya pemilik registrasi confirmed/waitlisted; selain itu 404 (AC06).
 * - Upsert per (registrasi, versi skema); `submitted_at` pertama tidak ditimpa.
 * - Respons POST minimal (tanpa teks bebas) karena route memakai Idempotency.
 */
class AssessmentController extends Controller
{
    public function show(Request $request, string $registrationId): JsonResponse
    {
        $registration = $this->registration($request, $registrationId);
        $assessment = Assessment::query()->where('registration_id', $registration->id)->where('schema_version', CheckInSchema::VERSION)->first();

        return response()->json(['data' => [
            'schema' => ['version' => CheckInSchema::VERSION, 'questions' => CheckInSchema::questions()],
            'answers' => $assessment?->answers_json,
            'submitted_at' => $assessment?->submitted_at?->toIso8601ZuluString(),
            'updated_at' => $assessment?->updated_at?->toIso8601ZuluString(),
        ]]);
    }

    public function store(Request $request, string $registrationId): JsonResponse
    {
        $registration = $this->registration($request, $registrationId);
        $answers = $request->validate(CheckInSchema::rules())['answers'];
        $answers['support'] = array_values(array_unique($answers['support']));
        $answers['january_step'] = filled($answers['january_step'] ?? null) ? trim($answers['january_step']) : null;

        $created = DB::transaction(function () use ($registration, $answers) {
            $existing = Assessment::query()->where('registration_id', $registration->id)
                ->where('schema_version', CheckInSchema::VERSION)->lockForUpdate()->first();
            if ($existing !== null) {
                $existing->forceFill(['answers_json' => $answers, 'updated_at' => now()])->save();

                return false;
            }
            Assessment::query()->create([
                'registration_id' => $registration->id,
                'schema_version' => CheckInSchema::VERSION,
                'answers_json' => $answers,
                'submitted_at' => now(),
            ]);

            return true;
        });

        return response()->json(['data' => ['status' => 'saved', 'schema_version' => CheckInSchema::VERSION]], $created ? 201 : 200);
    }

    private function registration(Request $request, string $id): Registration
    {
        return Registration::query()
            ->whereKey($id)
            ->where('user_id', $request->user()->id)
            ->whereIn('status', [Registration::CONFIRMED, Registration::WAITLISTED])
            ->firstOrFail();
    }
}
