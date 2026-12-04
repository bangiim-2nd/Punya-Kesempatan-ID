import type { NextConfig } from "next";

/** Header dasar untuk semua halaman (Blueprint v1.1 §16). */
const securityHeaders = [
  // CSP: mode Report-Only dulu (tidak memblokir) sampai nonce diterapkan di E05;
  // naikkan ke Content-Security-Policy sebelum go-live. HSTS menunggu domain final.
  {
    key: "Content-Security-Policy-Report-Only",
    value: "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'",
  },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
];

/**
 * Halaman & endpoint pribadi: tidak di-cache dan tidak diindeks (§6, §13).
 * Dipasang di level config agar berlaku walau halaman belum ada (E03/E05).
 */
const privateHeaders = [
  { key: "Cache-Control", value: "no-store, max-age=0" },
  { key: "X-Robots-Tag", value: "noindex, nofollow" },
];

const nextConfig: NextConfig = {
  cacheComponents: true,
  partialPrefetching: true,
  poweredByHeader: false,
  transpilePackages: ["@bukajalan/design-tokens"],
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async redirects() {
    // ADR-001: landing di `/`; `/buka-jalan` permanen ke `/` (Next memakai 308 = setara 301).
    return [{ source: "/buka-jalan", destination: "/", permanent: true }];
  },
  async headers() {
    return [
      { source: "/:path*", headers: securityHeaders },
      { source: "/buka-jalan/paspor/:path*", headers: privateHeaders },
      { source: "/buka-jalan/paspor", headers: privateHeaders },
      { source: "/buka-jalan/:edition/konfirmasi", headers: privateHeaders },
      // Halaman bertoken di query string: tanpa Referer sama sekali.
      { source: "/verifikasi-email", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/masuk", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/masuk/:path*", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/api/bff/:path*", headers: privateHeaders },
    ];
  },
};

export default nextConfig;
