<?php

namespace App\Modules\Registration\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Support\ClientIp;
use App\Modules\Registration\Actions\CancelRegistration;
use App\Modules\Registration\Actions\SubmitRegistration;
use App\Modules\Registration\Models\Registration;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Registrasi (Blueprint §12): publik via BFF + milik pengguna (/me/registrations).
 * Semua akses /me memakai scope owner → registrasi orang lain = 404 (AC06).
 */
class RegistrationController extends Controller
{
    /** POST /programs/{slug}/registrations — selalu 202 generik bila input valid (§12). */
    public function submit(Request $request, string $slug, SubmitRegistration $submit): JsonResponse
    {
        $data = $request->validate([
            // Nama tidak boleh memuat URL/domain/email: mencegah formulir anonim dipakai
            // untuk menyisipkan teks mirip phishing (review privacy E04 P1).
            'name' => ['required', 'string', 'min:1', 'max:60', 'regex:/\S/',
                'not_regex:/(:\/\/|www\.|@|[a-z0-9-]+\.(com|net|org|id|co|io|xyz|info|biz|me|link|site|online|top|ly)\b)/i'],
            'email' => ['required', 'string', 'email:rfc', 'max:120'],
            'lab_code' => ['required', 'string', Rule::in(['career', 'skill', 'creator'])],
            'privacy_notice_version' => ['required', 'string', Rule::in([config('bukajalan.privacy_notice_version')])],
            'service_consent' => ['required', 'accepted'],
            // Kebijakan usia TBD → hanya dewasa; tanpa tanggal lahir (data minimal).
            'age_confirmed' => ['required', 'accepted'],
            'follow_up_opt_in' => ['sometimes', 'boolean'],
        ], [
            'service_consent.accepted' => 'Persetujuan layanan wajib dicentang.',
            'age_confirmed.accepted' => 'Saat ini layanan hanya untuk peserta berusia 18 tahun ke atas.',
            'name.not_regex' => 'Nama tidak boleh berisi alamat web atau email.',
            'privacy_notice_version.in' => 'Pemberitahuan privasi telah diperbarui. Muat ulang halaman.',
        ]);

        $submit($slug, $data, ClientIp::of($request));

        return response()->json(['data' => ['status' => 'received']], 202);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = Registration::query()
            ->with(['program:id,slug,title,starts_at', 'lab:id,code,title', 'passport:id,registration_id,status'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(fn (Registration $r) => $this->present($r));

        return response()->json(['data' => $rows]);
    }

    public function cancel(Request $request, string $id, CancelRegistration $cancel): JsonResponse
    {
        $reg = $this->owned($request->user(), $id);
        $reg = $cancel($reg->id);

        return response()->json(['data' => ['id' => $reg->id, 'status' => $reg->status]]);
    }

    /**
     * Joining info (Zoom) — hanya owner + confirmed + sudah dirilis operator (AC05).
     */
    public function joiningInfo(Request $request, string $id): JsonResponse
    {
        $reg = $this->owned($request->user(), $id);

        if ($reg->status !== Registration::CONFIRMED) {
            throw new ApiException(403, 'NOT_ELIGIBLE', 'Informasi akses hanya untuk peserta terkonfirmasi.');
        }

        $program = $reg->program()->firstOrFail();
        // Waktu rilis di masa depan = belum dirilis (review privacy E04 MINOR 1).
        $released = $program->joining_info_released_at !== null
            && $program->joining_info_released_at->lessThanOrEqualTo(now())
            && filled($program->joining_info);

        return response()->json(['data' => [
            'available' => $released,
            'joining_info' => $released ? $program->joining_info : null,
        ]], 200, ['Cache-Control' => 'no-store']);
    }

    private function owned(User $user, string $id): Registration
    {
        // Scope owner di query → milik orang lain tidak dapat dibedakan dari "tidak ada".
        return Registration::query()->where('user_id', $user->id)->whereKey($id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(Registration $r): array
    {
        return [
            'id' => $r->id,
            'program_slug' => $r->program->slug,
            'program_title' => $r->program->title,
            'lab_code' => $r->lab->code,
            'lab_title' => $r->lab->title,
            'status' => $r->status,
            'confirmed_at' => $r->confirmed_at?->toIso8601ZuluString(),
            'passport_id' => $r->status === Registration::CONFIRMED ? $r->passport?->id : null,
            'can_cancel' => in_array($r->status, [Registration::PENDING, Registration::WAITLISTED, Registration::CONFIRMED], true),
        ];
    }
}
