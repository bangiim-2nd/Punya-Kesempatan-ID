/**
 * Header keamanan portal (Blueprint v1.1 §16, E08-a / ADR-017).
 *
 * - CSP di-ENFORCE pada build produksi. `script-src` masih memerlukan 'unsafe-inline' karena
 *   shell statis Cache Components/PPR tidak dapat membawa nonce per-request; risiko ditekan
 *   dengan: tanpa skrip pihak ketiga, tanpa dangerouslySetInnerHTML, connect-src 'self',
 *   object-src 'none', base-uri 'none', frame-ancestors 'none'.
 * - Mode dev: Report-Only + 'unsafe-eval' (React dev/HMR) agar pengembangan tidak terblokir.
 * - HSTS hanya bila BJ_HSTS=true (setelah domain & TLS final stabil, §16).
 */
export type Header = { key: string; value: string };

export function contentSecurityPolicy(production: boolean, httpsOnly = false): string {
  return [
    "default-src 'self'",
    `script-src 'self' 'unsafe-inline'${production ? "" : " 'unsafe-eval'"}`,
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' data: blob:",
    "font-src 'self'",
    `connect-src 'self'${production ? "" : " ws:"}`,
    "object-src 'none'",
    "base-uri 'none'",
    "form-action 'self'",
    "frame-ancestors 'none'",
    // Hanya setelah HTTPS final (sama dengan HSTS); di http lokal akan memutus aset.
    ...(httpsOnly ? ["upgrade-insecure-requests"] : []),
  ].join("; ");
}

export function securityHeaders(env: { production: boolean; hsts: boolean }): Header[] {
  const headers: Header[] = [
    {
      key: env.production ? "Content-Security-Policy" : "Content-Security-Policy-Report-Only",
      value: contentSecurityPolicy(env.production, env.hsts),
    },
    { key: "X-Content-Type-Options", value: "nosniff" },
    { key: "X-Frame-Options", value: "DENY" },
    { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
    { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), interest-cohort=()" },
    { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
  ];

  if (env.hsts) {
    headers.push({ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" });
  }

  return headers;
}

/** Halaman & endpoint pribadi: tidak di-cache dan tidak diindeks (§6, §13). */
export const privateHeaders: Header[] = [
  { key: "Cache-Control", value: "no-store, max-age=0" },
  { key: "X-Robots-Tag", value: "noindex, nofollow" },
];
