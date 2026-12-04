/** BFF registrasi (E04): Idempotency-Key diteruskan apa adanya bila valid; slug divalidasi; CSRF. */
import { NextRequest } from "next/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { POST } from "./[slug]/route";

const ORIGIN = "https://portal.test";
const fetchMock = vi.fn();
beforeEach(() => {
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});
afterEach(() => vi.unstubAllGlobals());

function post(slug: string, headers: Record<string, string> = {}) {
  const req = new NextRequest(`${ORIGIN}/api/bff/registrations/${slug}`, {
    method: "POST",
    headers: { origin: ORIGIN, "content-type": "application/json", ...headers },
    body: JSON.stringify({ name: "A", email: "a@example.test", lab_code: "career" }),
  });
  return POST(req, { params: Promise.resolve({ slug }) });
}

describe("POST /api/bff/registrations/[slug]", () => {
  it("meneruskan ke endpoint program dengan Idempotency-Key dari form", async () => {
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ data: { status: "received" } }), { status: 202 }));

    const res = await post("00", { "idempotency-key": "6f1c2b8e-0d1a-4f7a-9a51-2a7d3c1e9b10" });
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];

    expect(res.status).toBe(202);
    expect(url).toBe("http://backend.internal/api/v1/programs/00/registrations");
    expect(new Headers(init.headers).get("idempotency-key")).toBe("6f1c2b8e-0d1a-4f7a-9a51-2a7d3c1e9b10");
  });

  it("membuang Idempotency-Key berformat buruk", async () => {
    fetchMock.mockResolvedValue(new Response("{}", { status: 428 }));
    await post("00", { "idempotency-key": "<script>alert(1)</script>" });
    expect(new Headers((fetchMock.mock.calls[0][1] as RequestInit).headers).get("idempotency-key")).toBeNull();
  });

  it.each(["../auth", "00%2F..", "BESAR", "a".repeat(61)])("menolak slug tidak valid: %s", async (slug) => {
    const res = await post(slug);
    expect(res.status).toBe(404);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("menolak lintas origin", async () => {
    const res = await post("00", { origin: "https://evil.example" });
    expect(res.status).toBe(403);
    expect(fetchMock).not.toHaveBeenCalled();
  });
});
