<?php

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hanya BFF Next.js (server-side) yang boleh memanggil endpoint ber-sesi.
 * - X-BFF-Auth dibandingkan constant-time dengan secret server.
 * - Setelah lolos, request ditandai `bff_verified`; guard peserta HANYA membaca
 *   X-Session-Ref pada request bertanda ini.
 * - Header identitas lain dari browser (X-User-Id, dsb.) tidak pernah dibaca.
 */
class VerifyBffRequest
{
    public const ATTRIBUTE = 'bff_verified';

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('bukajalan.bff_service_secret');
        $given = (string) $request->headers->get('X-BFF-Auth', '');

        if ($secret === '' || $given === '' || ! hash_equals($secret, $given)) {
            throw new AuthenticationException;
        }

        $request->attributes->set(self::ATTRIBUTE, true);

        return $next($request);
    }
}
