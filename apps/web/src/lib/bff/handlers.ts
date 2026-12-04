import { NextResponse, type NextRequest } from "next/server";
import { backendFetch, bffError, clientIpOf } from "./backend";
import { SESSION_COOKIE, siteOrigin } from "./config";
import { isJsonRequest, isSameOriginRequest } from "./csrf";
import { clearSessionCookie, setSessionCookie } from "./session-cookie";

const NO_STORE = { "Cache-Control": "no-store" };

type BackendSession = { token: string; expires_at: string };

/** Penjaga umum mutasi: same-origin + JSON. */
export function guardMutation(req: Request): Response | null {
  if (!isSameOriginRequest(req, siteOrigin())) {
    return bffError(403, "CSRF_REJECTED", "Permintaan ditolak.");
  }
  if (!isJsonRequest(req)) {
    return bffError(415, "UNSUPPORTED_MEDIA_TYPE", "Gunakan application/json.");
  }
  return null;
}

async function readJson(req: Request): Promise<unknown> {
  try {
    return await req.json();
  } catch {
    return {};
  }
}

/**
 * Endpoint backend yang MENERBITKAN sesi (login, verifikasi, reset sandi).
 * Token sesi dipindahkan ke cookie HttpOnly dan DIHAPUS dari body sebelum
 * diteruskan ke browser.
 */
export async function forwardSessionIssuing(req: NextRequest, backendPath: string): Promise<Response> {
  const blocked = guardMutation(req);
  if (blocked) return blocked;

  let upstream: Response;
  try {
    upstream = await backendFetch(backendPath, { method: "POST", body: await readJson(req), clientIp: clientIpOf(req) });
  } catch {
    return bffError(503, "BACKEND_UNAVAILABLE", "Layanan sedang tidak dapat dihubungi. Coba lagi.");
  }

  const body = (await upstream.json().catch(() => ({}))) as {
    data?: Record<string, unknown> & { session?: BackendSession };
  };

  const session = body.data?.session;
  if (body.data) delete body.data.session;

  const res = NextResponse.json(body, { status: upstream.status, headers: NO_STORE });
  if (upstream.ok && session?.token && session.expires_at) {
    // Sesi lama di cookie yang akan ditimpa dicabut di server (review QA E03 M5).
    const previous = req.cookies.get(SESSION_COOKIE)?.value;
    if (previous && previous !== session.token) {
      await backendFetch("auth/logout", { method: "POST", body: {}, sessionToken: previous, clientIp: clientIpOf(req) }).catch(
        () => null,
      );
    }
    setSessionCookie(res, session.token, session.expires_at);
  }
  return res;
}

/** Endpoint tanpa sesi yang hanya diteruskan (mis. lupa sandi). */
export async function forwardPublicMutation(req: NextRequest, backendPath: string): Promise<Response> {
  const blocked = guardMutation(req);
  if (blocked) return blocked;

  try {
    const upstream = await backendFetch(backendPath, {
      method: "POST",
      body: await readJson(req),
      clientIp: clientIpOf(req),
      idempotencyKey: req.headers.get("idempotency-key"),
    });
    return new NextResponse(upstream.body, {
      status: upstream.status,
      headers: { "Content-Type": "application/json", ...NO_STORE },
    });
  } catch {
    return bffError(503, "BACKEND_UNAVAILABLE", "Layanan sedang tidak dapat dihubungi. Coba lagi.");
  }
}

export async function logout(req: NextRequest): Promise<Response> {
  const blocked = guardMutation(req);
  if (blocked) return blocked;

  const token = req.cookies.get(SESSION_COOKIE)?.value;
  if (token) {
    // Revoke di server; abaikan kegagalan jaringan — cookie tetap dihapus.
    await backendFetch("auth/logout", { method: "POST", body: {}, sessionToken: token, clientIp: clientIpOf(req) }).catch(() => null);
  }

  const res = NextResponse.json({ data: { status: "logged_out" } }, { headers: NO_STORE });
  clearSessionCookie(res);
  return res;
}

/**
 * Proxy ber-sesi untuk data milik pengguna. Allowlist path: hanya `me` dan `me/*`.
 * Endpoint auth tidak bisa dicapai lewat sini.
 */
export const PROXY_ALLOWLIST = [/^me$/, /^me\/[a-z0-9/_-]+$/];

export async function proxyMe(req: NextRequest, segments: string[]): Promise<Response> {
  const path = segments.join("/");
  if (!PROXY_ALLOWLIST.some((re) => re.test(path))) {
    return bffError(404, "NOT_FOUND", "Data tidak ditemukan.");
  }

  if (req.method !== "GET") {
    const blocked = guardMutation(req);
    if (blocked) return blocked;
  }

  const token = req.cookies.get(SESSION_COOKIE)?.value ?? null;
  if (!token) return bffError(401, "UNAUTHENTICATED", "Silakan masuk terlebih dahulu.");

  let upstream: Response;
  try {
    upstream = await backendFetch(path + req.nextUrl.search, {
      method: req.method,
      body: req.method === "GET" ? undefined : await readJson(req),
      sessionToken: token,
      clientIp: clientIpOf(req),
      idempotencyKey: req.headers.get("idempotency-key"),
    });
  } catch {
    return bffError(503, "BACKEND_UNAVAILABLE", "Layanan sedang tidak dapat dihubungi. Coba lagi.");
  }

  const res = new NextResponse(upstream.body, {
    status: upstream.status,
    headers: { "Content-Type": upstream.headers.get("Content-Type") ?? "application/json", ...NO_STORE },
  });
  // Sesi tidak berlaku lagi di server → bersihkan cookie.
  if (upstream.status === 401) clearSessionCookie(res);
  return res;
}
