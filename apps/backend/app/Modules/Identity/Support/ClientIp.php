<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Http\Middleware\VerifyBffRequest;
use Illuminate\Http\Request;

/**
 * IP klien asli untuk rate limiting (review privacy E03 B1).
 *
 * Semua request ber-sesi datang dari server BFF, sehingga `$request->ip()` adalah
 * IP BFF — limiter per IP menjadi global. BFF meneruskan IP pengunjung lewat
 * `X-Client-IP`; header ini HANYA dipercaya pada request yang lolos VerifyBffRequest
 * (secret server). Request lain tetap memakai IP koneksi.
 *
 * IP dipakai sebagai kunci limiter (di-hash oleh cache). Untuk aktor tamu, middleware
 * Idempotency menyimpan HMAC(IP, APP_KEY) di `idempotency_keys.actor_ref` selama 24 jam —
 * pseudonim, bukan anonim: pemegang APP_KEY dapat mencocokkannya (ruang IPv4 kecil).
 */
final class ClientIp
{
    public static function of(Request $request): string
    {
        if ($request->attributes->get(VerifyBffRequest::ATTRIBUTE) === true) {
            $forwarded = trim((string) $request->headers->get('X-Client-IP', ''));
            if ($forwarded !== '' && filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }

        return (string) $request->ip();
    }
}
