import { describe, expect, it } from "vitest";
import { contentSecurityPolicy, securityHeaders } from "./security-headers";

const get = (headers: { key: string; value: string }[], key: string) => headers.find((h) => h.key === key)?.value;

describe("security headers (§16, ADR-017)", () => {
  it("meng-enforce CSP di produksi tanpa eval dan tanpa sumber pihak ketiga", () => {
    const h = securityHeaders({ production: true, hsts: false });
    const csp = get(h, "Content-Security-Policy");

    expect(csp).toBeDefined();
    expect(get(h, "Content-Security-Policy-Report-Only")).toBeUndefined();
    expect(csp).not.toContain("unsafe-eval");
    expect(csp).toContain("frame-ancestors 'none'");
    expect(csp).toContain("object-src 'none'");
    expect(csp).toContain("base-uri 'none'");
    expect(csp).toContain("connect-src 'self'");
    expect(csp).not.toMatch(/https?:\/\//); // tidak ada origin eksternal
  });

  it("memakai Report-Only di dev agar HMR tidak terblokir", () => {
    const h = securityHeaders({ production: false, hsts: false });
    expect(get(h, "Content-Security-Policy")).toBeUndefined();
    expect(get(h, "Content-Security-Policy-Report-Only")).toContain("'unsafe-eval'");
  });

  it("HSTS hanya bila diaktifkan eksplisit", () => {
    expect(get(securityHeaders({ production: true, hsts: false }), "Strict-Transport-Security")).toBeUndefined();
    expect(get(securityHeaders({ production: true, hsts: true }), "Strict-Transport-Security")).toBe("max-age=31536000; includeSubDomains");
  });

  it("selalu memasang anti-framing, nosniff, dan COOP", () => {
    const h = securityHeaders({ production: true, hsts: false });
    expect(get(h, "X-Frame-Options")).toBe("DENY");
    expect(get(h, "X-Content-Type-Options")).toBe("nosniff");
    expect(get(h, "Cross-Origin-Opener-Policy")).toBe("same-origin");
    expect(contentSecurityPolicy(true, true)).toContain("upgrade-insecure-requests");
    expect(contentSecurityPolicy(true, false)).not.toContain("upgrade-insecure-requests");
  });
});
