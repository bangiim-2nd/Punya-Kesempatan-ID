/**
 * BFF (ADR-003, Blueprint §5): token sesi tidak pernah ke browser, CSRF,
 * allowlist proxy, dan header browser tidak diteruskan ke backend.
 */
import { NextRequest } from "next/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { safeNext } from "@/components/auth/ui";
import { isSameOriginRequest } from "./csrf";
import { forwardPublicMutation, forwardSessionIssuing, logout, proxyMe } from "./handlers";

const ORIGIN = "https://portal.test";
const TOKEN = "A".repeat(64);
const fetchMock = vi.fn();

beforeEach(() => {
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});
afterEach(() => vi.unstubAllGlobals());

function req(path: string, init: { method?: string; body?: unknown; headers?: Record<string, string>; cookie?: string } = {}) {
  const headers = new Headers({ origin: ORIGIN, "content-type": "application/json", ...init.headers });
  if (init.cookie) headers.set("cookie", init.cookie);
  return new NextRequest(`${ORIGIN}${path}`, {
    method: init.method ?? "POST",
    headers,
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
  });
}

function upstreamJson(body: unknown, status = 200) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

describe("forwardSessionIssuing", () => {
  it("memindahkan token sesi ke cookie HttpOnly dan menghapusnya dari body", async () => {
    fetchMock.mockResolvedValue(
      upstreamJson({ data: { status: "verified", session: { token: TOKEN, expires_at: "2030-01-01T00:00:00Z" } } }),
    );

    const res = await forwardSessionIssuing(req("/api/bff/auth/verify", { body: { token: "x".repeat(64) } }), "auth/verify-email");
    const text = await res.text();
    const cookie = res.headers.get("set-cookie") ?? "";

    expect(res.status).toBe(200);
    expect(text).not.toContain(TOKEN);
    expect(JSON.parse(text)).toEqual({ data: { status: "verified" } });
    expect(cookie).toContain(`bj_sid=${TOKEN}`);
    expect(cookie.toLowerCase()).toContain("httponly");
    expect(cookie.toLowerCase()).toContain("samesite=lax");
    expect(cookie).toContain("Path=/");
    expect(res.headers.get("cache-control")).toBe("no-store");
  });

  it("tidak memasang cookie saat backend menolak", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ error: { code: "TOKEN_INVALID", message: "x" } }, 422));

    const res = await forwardSessionIssuing(req("/api/bff/auth/verify", { body: {} }), "auth/verify-email");

    expect(res.status).toBe(422);
    expect(res.headers.get("set-cookie")).toBeNull();
  });

  it("menolak permintaan lintas origin tanpa memanggil backend (CSRF)", async () => {
    const res = await forwardSessionIssuing(
      req("/api/bff/auth/login", { body: { email: "a@b.id" }, headers: { origin: "https://evil.example" } }),
      "auth/login",
    );

    expect(res.status).toBe(403);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("menolak body non-JSON (form lintas situs)", async () => {
    const res = await forwardSessionIssuing(
      req("/api/bff/auth/login", { headers: { "content-type": "application/x-www-form-urlencoded" } }),
      "auth/login",
    );
    expect(res.status).toBe(415);
  });

  it("mengirim secret BFF dari server dan tidak meneruskan header browser", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ data: { status: "link_sent" } }, 202));

    await forwardSessionIssuing(
      req("/api/bff/auth/login", {
        body: { email: "a@b.id" },
        headers: { "x-user-id": "korban", authorization: "Bearer curian", "x-bff-auth": "palsu" }, // bj-guardrail-ignore: header palsu dari "browser" untuk membuktikan TIDAK diteruskan
        cookie: "lain=1",
      }),
      "auth/login",
    );

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    const sent = new Headers(init.headers);
    expect(url).toBe("http://backend.internal/api/v1/auth/login");
    expect(sent.get("x-bff-auth")).toBe("test-bff-secret-0123456789abcdef0123");
    expect(sent.get("x-user-id")).toBeNull();
    expect(sent.get("authorization")).toBeNull();
    expect(sent.get("cookie")).toBeNull();
  });
});

describe("proxyMe", () => {
  it.each([["auth", "login"], ["me", "..", "auth"], ["programs", "00"], ["admin", "x"]])(
    "menolak path di luar allowlist: %s",
    async (...segments) => {
      const res = await proxyMe(req("/api/bff/x", { method: "GET", cookie: `bj_sid=${TOKEN}` }), segments);
      expect(res.status).toBe(404);
      expect(fetchMock).not.toHaveBeenCalled();
    },
  );

  it("mewajibkan cookie sesi", async () => {
    const res = await proxyMe(req("/api/bff/me", { method: "GET" }), ["me"]);
    expect(res.status).toBe(401);
  });

  it("meneruskan sesi dari cookie sebagai X-Session-Ref", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ data: { name: "A" } }));

    const res = await proxyMe(req("/api/bff/me", { method: "GET", cookie: `bj_sid=${TOKEN}` }), ["me"]);
    const sent = new Headers((fetchMock.mock.calls[0][1] as RequestInit).headers);

    expect(res.status).toBe(200);
    expect(sent.get("x-session-ref")).toBe(TOKEN);
    expect(sent.get("cookie")).toBeNull();
  });

  it("menghapus cookie bila sesi sudah tidak berlaku di server", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ error: { code: "UNAUTHENTICATED" } }, 401));

    const res = await proxyMe(req("/api/bff/me", { method: "GET", cookie: `bj_sid=${TOKEN}` }), ["me"]);

    expect(res.status).toBe(401);
    expect(res.headers.get("set-cookie")).toMatch(/bj_sid=;.*Max-Age=0/i);
  });

  it("menerapkan CSRF pada mutasi me/*", async () => {
    const res = await proxyMe(
      req("/api/bff/me/consents", { body: {}, cookie: `bj_sid=${TOKEN}`, headers: { origin: "https://evil.example" } }),
      ["me", "consents"],
    );
    expect(res.status).toBe(403);
  });
});

describe("logout", () => {
  it("mencabut sesi di backend dan menghapus cookie", async () => {
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }));

    const res = await logout(req("/api/bff/auth/logout", { body: {}, cookie: `bj_sid=${TOKEN}` }));
    const sent = new Headers((fetchMock.mock.calls[0][1] as RequestInit).headers);

    expect(fetchMock.mock.calls[0][0]).toBe("http://backend.internal/api/v1/auth/logout");
    expect(sent.get("x-session-ref")).toBe(TOKEN);
    expect(res.headers.get("set-cookie")).toMatch(/bj_sid=;.*Max-Age=0/i);
  });

  it("tetap menghapus cookie walau backend tidak dapat dihubungi", async () => {
    fetchMock.mockRejectedValue(new Error("down"));

    const res = await logout(req("/api/bff/auth/logout", { body: {}, cookie: `bj_sid=${TOKEN}` }));
    expect(res.headers.get("set-cookie")).toMatch(/Max-Age=0/i);
  });
});

describe("csrf & redirect", () => {
  it("menerima same-origin via Sec-Fetch-Site bila Origin tidak ada", () => {
    const r = new Request(`${ORIGIN}/x`, { method: "POST", headers: { "sec-fetch-site": "same-origin" } });
    expect(isSameOriginRequest(r, ORIGIN)).toBe(true);
    expect(isSameOriginRequest(new Request(`${ORIGIN}/x`, { method: "POST" }), ORIGIN)).toBe(false);
  });

  it.each(["https://evil.example", "//evil.example", "/\\evil.example", "", undefined])(
    "mencegah open redirect: %s",
    (next) => {
      expect(safeNext(next)).toBe("/buka-jalan/paspor");
    },
  );

  it("mengizinkan path internal", () => {
    expect(safeNext("/buka-jalan/00")).toBe("/buka-jalan/00");
  });
});

describe("hardening review E03", () => {
  it.each(["/\t/evil.example", "/\n/evil.example", "/\r\n/evil.example", "/%09/evil.example", "/\/evil.example"])(
    "mencegah open redirect berkarakter kontrol: %j",
    (n) => {
      expect(safeNext(decodeURIComponent(n))).toBe("/buka-jalan/paspor");
    },
  );

  it("mempertahankan query & hash pada path internal", () => {
    expect(safeNext("/buka-jalan/00?lab=career#registrasi")).toBe("/buka-jalan/00?lab=career#registrasi");
  });

  it("meneruskan IP klien dari proxy sebagai X-Client-IP", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ data: { status: "link_sent" } }, 202));

    await forwardSessionIssuing(
      req("/api/bff/auth/login", { body: { email: "a@b.id" }, headers: { "x-forwarded-for": "203.0.113.7, 10.0.0.1" } }),
      "auth/login",
    );

    expect(new Headers((fetchMock.mock.calls[0][1] as RequestInit).headers).get("x-client-ip")).toBe("203.0.113.7");
  });

  it("tidak meneruskan X-Client-IP yang bukan format IP", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ data: {} }, 202));

    await forwardSessionIssuing(
      req("/api/bff/auth/login", { body: {}, headers: { "x-forwarded-for": "<script>" } }),
      "auth/login",
    );

    expect(new Headers((fetchMock.mock.calls[0][1] as RequestInit).headers).get("x-client-ip")).toBeNull();
  });

  it("mencabut sesi lama saat login baru menimpa cookie", async () => {
    const NEW = "B".repeat(64);
    fetchMock
      .mockResolvedValueOnce(upstreamJson({ data: { status: "verified", session: { token: NEW, expires_at: "2030-01-01T00:00:00Z" } } }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }));

    const res = await forwardSessionIssuing(
      req("/api/bff/auth/verify", { body: { token: "x".repeat(64) }, cookie: `bj_sid=${TOKEN}` }),
      "auth/verify-email",
    );

    expect(fetchMock.mock.calls[1][0]).toBe("http://backend.internal/api/v1/auth/logout");
    expect(new Headers((fetchMock.mock.calls[1][1] as RequestInit).headers).get("x-session-ref")).toBe(TOKEN);
    expect(res.headers.get("set-cookie")).toContain(`bj_sid=${NEW}`);
  });

  it("mengembalikan 503 saat backend mati pada proxy", async () => {
    fetchMock.mockRejectedValue(new Error("ECONNREFUSED"));
    const res = await proxyMe(req("/api/bff/me", { method: "GET", cookie: `bj_sid=${TOKEN}` }), ["me"]);
    expect(res.status).toBe(503);
  });

  it("menolak Origin null dan path ter-encode yang memuat titik", async () => {
    const nullOrigin = await forwardSessionIssuing(
      req("/api/bff/auth/login", { body: {}, headers: { origin: "null" } }),
      "auth/login",
    );
    expect(nullOrigin.status).toBe(403);

    const traversal = await proxyMe(
      req("/api/bff/x", { method: "GET", cookie: `bj_sid=${TOKEN}` }),
      ["me", decodeURIComponent("consents%2F..%2F..%2Fauth")],
    );
    expect(traversal.status).toBe(404);
    expect(fetchMock).not.toHaveBeenCalled();
  });
});

describe("forwardPublicMutation", () => {
  it("menolak lintas origin tanpa memanggil backend", async () => {
    const res = await forwardPublicMutation(
      req("/api/bff/auth/password/forgot", { body: { email: "a@b.id" }, headers: { origin: "https://evil.example" } }),
      "auth/password/forgot",
    );
    expect(res.status).toBe(403);
    expect(fetchMock).not.toHaveBeenCalled();
  });
});

describe("paspor (E05)", () => {
  it("meneruskan PUT jalur paspor ber-sesi dengan CSRF", async () => {
    fetchMock.mockResolvedValue(upstreamJson({ data: { selected_path: "skill" } }));

    const res = await proxyMe(
      req("/api/bff/me/passports/01abc/path", { method: "PUT", body: { selected_path: "skill" }, cookie: `bj_sid=${TOKEN}` }),
      ["me", "passports", "01abc", "path"],
    );
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];

    expect(res.status).toBe(200);
    expect(url).toBe("http://backend.internal/api/v1/me/passports/01abc/path");
    expect(init.method).toBe("PUT");
    expect(new Headers(init.headers).get("x-session-ref")).toBe(TOKEN);
  });

  it("menolak PUT lintas origin", async () => {
    const res = await proxyMe(
      req("/api/bff/me/passports/01abc/path", { method: "PUT", body: {}, cookie: `bj_sid=${TOKEN}`, headers: { origin: "https://evil.example" } }),
      ["me", "passports", "01abc", "path"],
    );
    expect(res.status).toBe(403);
    expect(fetchMock).not.toHaveBeenCalled();
  });
});
