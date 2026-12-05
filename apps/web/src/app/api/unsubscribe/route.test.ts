import { NextRequest } from "next/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { POST } from "./route";

const TOKEN = `01m92jc7w1pb1a052m47wp36tq.${"a".repeat(64)}`;
const fetchMock = vi.fn();

beforeEach(() => vi.stubGlobal("fetch", fetchMock));
afterEach(() => {
  vi.unstubAllGlobals();
  fetchMock.mockReset();
});

/** Klien email (RFC 8058): POST form tanpa Origin/cookie. */
function oneClick(token: string) {
  return new NextRequest(`https://portal.test/api/unsubscribe?t=${encodeURIComponent(token)}`, {
    method: "POST",
    headers: { "content-type": "application/x-www-form-urlencoded" },
    body: "List-Unsubscribe=One-Click",
  });
}

describe("POST /api/unsubscribe (RFC 8058, AC11)", () => {
  it("menolak token berformat salah tanpa memanggil backend", async () => {
    const res = await POST(oneClick("bukan-token"));
    expect(res.status).toBe(400);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("meneruskan token ke backend dengan rahasia BFF dan tanpa cache", async () => {
    fetchMock.mockResolvedValue(Response.json({ data: { status: "unsubscribed" } }));
    const res = await POST(oneClick(TOKEN));

    expect(res.status).toBe(200);
    expect(res.headers.get("cache-control")).toContain("no-store");
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe("http://backend.internal/api/v1/unsubscribe/follow-up");
    expect(JSON.parse(init.body)).toEqual({ token: TOKEN });
    expect(new Headers(init.headers).get("x-bff-auth")).toBe("test-bff-secret-0123456789abcdef0123");
  });

  it("tidak membocorkan detail saat backend menolak", async () => {
    fetchMock.mockResolvedValue(Response.json({ error: { code: "INVALID_TOKEN" } }, { status: 422 }));
    const res = await POST(oneClick(TOKEN));
    expect(res.status).toBe(400);
    expect((await res.json()).error.code).toBe("INVALID_TOKEN");
  });
});
