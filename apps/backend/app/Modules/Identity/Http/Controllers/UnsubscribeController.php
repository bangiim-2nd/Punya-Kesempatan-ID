<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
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
        $userId = UnsubscribeToken::verify($token);
        $user = $userId === null ? null : User::query()->find($userId);

        if ($user === null) {
            return response()->json(['error' => ['code' => 'INVALID_TOKEN', 'message' => 'Tautan berhenti langganan tidak valid.']], 422);
        }

        $consents->withdraw($user, 'follow_up');

        return response()->json(['data' => ['status' => 'unsubscribed']]);
    }
}
