<?php

namespace App\Modules\Identity\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Permintaan penghapusan data oleh peserta sendiri (§9, ADR-019). Hanya dari sesi (AC06).
 * Membuat satu permintaan `pending` (idempoten); diproses super admin di Access & Privacy.
 */
class DeletionRequestController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $latest = DB::table('deletion_requests')->where('user_id', $request->user()->id)->orderByDesc('requested_at')->first();

        return response()->json(['data' => $latest === null ? null : [
            'status' => $latest->status,
            'requested_at' => CarbonImmutable::parse($latest->requested_at, 'UTC')->toIso8601ZuluString(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']], ['confirm.accepted' => 'Centang konfirmasi untuk melanjutkan.']);
        $userId = $request->user()->id;

        $created = DB::transaction(function () use ($userId) {
            $pending = DB::table('deletion_requests')->where('user_id', $userId)->where('status', 'pending')->lockForUpdate()->exists();
            if ($pending) {
                return false;
            }
            DB::table('deletion_requests')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $userId, 'status' => 'pending', 'requested_at' => now()]);

            return true;
        });

        return response()->json(['data' => ['status' => 'pending']], $created ? 201 : 200);
    }
}
