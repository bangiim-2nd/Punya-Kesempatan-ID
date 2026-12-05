<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Support\UnsubscribeToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Berhenti menerima pengingat tindak lanjut tanpa login (RFC 8058 one-click, AC11).
 * Hanya lewat BFF. Menarik consent follow_up → listener StopFollowUpsOnOptOut menghentikan
 * checkpoint & pengingat yang antre. Idempoten; respons tidak membocorkan data akun.
 */
class UnsubscribeController extends Controller
{
    public function followUp(Request $request, ConsentService $consents): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'max:100']])['token'];
        $consentId = UnsubscribeToken::verify($token);
        $consent = $consentId === null ? null : Consent::query()->where('purpose', 'follow_up')->find($consentId);
        $user = $consent === null ? null : User::query()->find($consent->user_id);

        if ($user === null) {
            return response()->json(['error' => ['code' => 'INVALID_TOKEN', 'message' => 'Tautan berhenti langganan tidak valid.']], 422);
        }

        // Consent yang ditautkan sudah ditarik → idempoten; opt-in ULANG (consent baru) tidak terpengaruh.
        if ($consent->withdrawn_at === null) {
            $consents->withdraw($user, 'follow_up');
        }

        return response()->json(['data' => ['status' => 'unsubscribed']]);
    }
}
