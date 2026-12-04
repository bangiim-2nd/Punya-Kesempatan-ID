<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Services\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Data milik pengguna yang sedang masuk. Tidak ada parameter user id — identitas
 * selalu dari sesi (AC06: tidak ada jalur untuk menebak ID pengguna lain).
 */
class MeController extends Controller
{
    /** Consent yang dapat diatur sendiri; `service` diberikan saat registrasi (E04). */
    private const SELF_SERVICE_PURPOSES = ['follow_up', 'research_aggregate'];

    public function show(Request $request, LoginMethod $method): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'login_method' => $method->name(),
            'has_password' => $user->password !== null,
        ]]);
    }

    public function consents(Request $request): JsonResponse
    {
        $rows = $request->user()->consents()->orderByDesc('granted_at')->get()
            ->map(fn (Consent $c) => [
                'purpose' => $c->purpose,
                'policy_version' => $c->policy_version,
                'granted_at' => $c->granted_at->toIso8601ZuluString(),
                'withdrawn_at' => $c->withdrawn_at?->toIso8601ZuluString(),
                'active' => $c->isActive(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function grantConsent(Request $request, ConsentService $consents): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(self::SELF_SERVICE_PURPOSES)],
            'policy_version' => ['required', 'string', Rule::in([config('bukajalan.privacy_notice_version')])],
        ]);

        $consent = $consents->grant($request->user(), $data['purpose'], $data['policy_version']);

        return response()->json(['data' => [
            'purpose' => $consent->purpose,
            'policy_version' => $consent->policy_version,
            'active' => true,
        ]], 201);
    }

    public function withdrawConsent(Request $request, string $purpose, ConsentService $consents): JsonResponse
    {
        if (! in_array($purpose, self::SELF_SERVICE_PURPOSES, true)) {
            throw new NotFoundHttpException;
        }

        $consents->withdraw($request->user(), $purpose);

        return response()->json(['data' => ['purpose' => $purpose, 'active' => false]]);
    }

    /** Mode password: atur sandi pertama kali, atau ganti dengan sandi lama. */
    public function setPassword(Request $request, LoginMethod $method, SessionManager $sessions): JsonResponse
    {
        if ($method->name() !== 'password') {
            throw new NotFoundHttpException;
        }

        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => [$user->password === null ? 'nullable' : 'required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min((int) config('bukajalan.password.min_length'))->letters()->numbers()],
        ]);

        if ($user->password !== null && ! Hash::check((string) $data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        $user->forceFill(['password' => $data['password']])->save();

        // Cabut sesi lain; sesi aktif saat ini tetap berlaku.
        $current = $request->headers->get('X-Session-Ref');
        $user->getConnection()->table('participant_sessions')
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->where('token_hash', '!=', hash('sha256', (string) $current))
            ->update(['revoked_at' => now()]);

        return response()->json(['data' => ['has_password' => true]]);
    }
}
