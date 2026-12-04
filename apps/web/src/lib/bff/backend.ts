import { backendUrl, bffSecret } from "./config";

/**
 * Panggilan server-to-server ke Laravel. Header dibangun dari NOL —
 * tidak ada header browser (Cookie, Authorization, X-User-Id, dsb.) yang diteruskan.
 * Identitas hanya lewat X-Session-Ref (token opaque dari cookie HttpOnly) +
 * X-BFF-Auth (secret server) yang diverifikasi backend.
 */
export async function backendFetch(
  path: string,
  init: { method?: string; body?: unknown; sessionToken?: string | null } = {},
): Promise<Response> {
  const headers = new Headers({
    Accept: "application/json",
    "X-BFF-Auth": bffSecret(),
    "X-Request-Id": crypto.randomUUID(),
  });
  if (init.sessionToken) headers.set("X-Session-Ref", init.sessionToken);
  if (init.body !== undefined) headers.set("Content-Type", "application/json");

  return fetch(`${backendUrl()}/api/v1/${path.replace(/^\/+/, "")}`, {
    method: init.method ?? "GET",
    headers,
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
    cache: "no-store",
    signal: AbortSignal.timeout(10_000),
  });
}

/** Envelope error generik ala §12 untuk kegagalan di sisi BFF. */
export function bffError(status: number, code: string, message: string): Response {
  return Response.json(
    { error: { code, message, fields: {}, request_id: null } },
    { status, headers: { "Cache-Control": "no-store" } },
  );
}
