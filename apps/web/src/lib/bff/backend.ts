import { backendUrl, bffSecret } from "./config";

/**
 * Panggilan server-to-server ke Laravel. Header dibangun dari NOL —
 * tidak ada header browser (Cookie, Authorization, X-User-Id, dsb.) yang diteruskan.
 * Identitas hanya lewat X-Session-Ref (token opaque dari cookie HttpOnly) +
 * X-BFF-Auth (secret server) yang diverifikasi backend.
 */
export async function backendFetch(
  path: string,
  init: {
    method?: string;
    body?: unknown;
    sessionToken?: string | null;
    clientIp?: string | null;
    idempotencyKey?: string | null;
  } = {},
): Promise<Response> {
  const headers = new Headers({
    Accept: "application/json",
    "X-BFF-Auth": bffSecret(),
    "X-Request-Id": crypto.randomUUID(),
  });
  if (init.sessionToken) headers.set("X-Session-Ref", init.sessionToken);
  // IP pengunjung untuk rate limit per klien di backend (bukan IP server BFF).
  if (init.clientIp) headers.set("X-Client-IP", init.clientIp);
  // Satu-satunya header dari browser yang diteruskan — divalidasi formatnya.
  if (init.idempotencyKey && /^[A-Za-z0-9_-]{8,120}$/.test(init.idempotencyKey)) {
    headers.set("Idempotency-Key", init.idempotencyKey);
  }
  if (init.body !== undefined) headers.set("Content-Type", "application/json");

  return fetch(`${backendUrl()}/api/v1/${path.replace(/^\/+/, "")}`, {
    method: init.method ?? "GET",
    headers,
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
    cache: "no-store",
    signal: AbortSignal.timeout(10_000),
  });
}

/**
 * IP pengunjung dari reverse proxy tepercaya. SYARAT DEPLOY: proxy di depan Next
 * WAJIB menimpa (bukan menambah) X-Forwarded-For / X-Real-IP — lihat ADR-010.
 * Hanya dipakai sebagai kunci rate limit; tidak disimpan.
 */
export function clientIpOf(req: Request): string | null {
  const first = req.headers.get("x-forwarded-for")?.split(",")[0]?.trim() || req.headers.get("x-real-ip")?.trim();
  if (!first) return null;
  // IPv4 / IPv6 sederhana; backend memvalidasi ulang dengan FILTER_VALIDATE_IP.
  return /^[0-9a-fA-F:.]{2,45}$/.test(first) ? first : null;
}

/** Envelope error generik ala §12 untuk kegagalan di sisi BFF. */
export function bffError(status: number, code: string, message: string): Response {
  return Response.json(
    { error: { code, message, fields: {}, request_id: null } },
    { status, headers: { "Cache-Control": "no-store" } },
  );
}
