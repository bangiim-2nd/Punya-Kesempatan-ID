<?php

namespace App\Support\Http;

use App\Modules\Identity\Support\ClientIp;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key untuk mutasi kritis (Blueprint §12; critical-patterns §6).
 *
 * Lingkup kunci = (Idempotency-Key, aktor, route). Aktor = ULID user bila masuk,
 * selain itu HMAC(IP klien) — IP mentah tidak disimpan (review privacy E01 #13).
 * - Kunci sama + payload sama → respons tersimpan diputar ulang (tanpa efek ganda).
 * - Kunci sama + payload beda → 409 IDEMPOTENCY_MISMATCH.
 * - Hanya respons < 500 (selain 429) yang disimpan, selama ttl_hours.
 * Body yang disimpan hanya untuk route yang memakai middleware ini dan TIDAK BOLEH
 * memuat data pribadi/free text — route ber-idempotency wajib membalas ID & status saja
 * (registrasi, cancel, action-plans, progress, follow-up responses, path).
 *
 * Pemakaian: ->middleware('idempotency') (opsional) atau 'idempotency:required'.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $key = (string) $request->headers->get('Idempotency-Key', '');

        if ($key === '') {
            if ($mode === 'required') {
                throw new ApiException(428, 'IDEMPOTENCY_KEY_REQUIRED', 'Header Idempotency-Key wajib untuk permintaan ini.');
            }

            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{8,120}$/', $key)) {
            throw new ApiException(422, 'VALIDATION_FAILED', 'Idempotency-Key tidak valid.', ['Idempotency-Key' => ['Format tidak valid.']]);
        }

        $actor = $this->actorRef($request);
        // Path KONKRET (bukan template route): kunci sama untuk registrasi/program berbeda
        // tidak boleh memutar ulang respons lain (review QA E04 PENTING-2).
        $route = substr($request->method().' '.$request->path(), 0, 160);
        // HMAC (bukan sha256 polos): payload memuat nama/email; tanpa APP_KEY hash tidak
        // dapat ditebak-cocokkan untuk target tertentu (review privacy E04 MINOR 2).
        $payloadHash = hash_hmac('sha256', (string) json_encode($this->canonical($request->all())), (string) config('app.key'));

        $stored = DB::table('idempotency_keys')
            ->where(['idem_key' => $key, 'actor_ref' => $actor, 'route' => $route])
            ->where('expires_at', '>', now())
            ->first();

        if ($stored !== null) {
            if (! hash_equals($stored->payload_sha256, $payloadHash)) {
                throw new ApiException(409, 'IDEMPOTENCY_MISMATCH', 'Idempotency-Key sudah dipakai untuk permintaan berbeda.');
            }

            return new JsonResponse(json_decode((string) $stored->response_body, true), $stored->response_status, ['Idempotent-Replayed' => 'true']);
        }

        $response = $next($request);

        $status = $response->getStatusCode();
        if ($status < 500 && $status !== 429 && $response instanceof JsonResponse) {
            // Baris kedaluwarsa dengan kunci sama dihapus dulu agar unique tidak menghalangi.
            DB::table('idempotency_keys')
                ->where(['idem_key' => $key, 'actor_ref' => $actor, 'route' => $route])
                ->where('expires_at', '<=', now())
                ->delete();

            try {
                DB::table('idempotency_keys')->insert([
                    'id' => (string) Str::ulid(),
                    'idem_key' => $key,
                    'actor_ref' => $actor,
                    'route' => $route,
                    'payload_sha256' => $payloadHash,
                    'response_status' => $status,
                    'response_body' => $response->getContent(),
                    'expires_at' => now()->addHours((int) config('bukajalan.idempotency.ttl_hours', 24)),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Permintaan kembar bersamaan; aksi di bawahnya sendiri idempoten.
            }
        }

        return $response;
    }

    private function actorRef(Request $request): string
    {
        $userId = $request->user('participant')?->getAuthIdentifier();
        if ($userId !== null) {
            return 'u:'.$userId;
        }

        return 'ip:'.substr(hash_hmac('sha256', ClientIp::of($request), (string) config('app.key')), 0, 60);
    }

    /** @param  array<mixed>  $data */
    private function canonical(array $data): array
    {
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->canonical($v);
            }
        }

        return $data;
    }
}
