import type { NextConfig } from "next";

import { privateHeaders, securityHeaders } from "./src/lib/security-headers";

/** Header keamanan (§16, ADR-017): CSP enforce di produksi, HSTS via BJ_HSTS=true. */
const baseHeaders = securityHeaders({
  production: process.env.NODE_ENV === "production",
  hsts: process.env.BJ_HSTS === "true",
});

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
      { source: "/:path*", headers: baseHeaders },
      { source: "/buka-jalan/paspor/:path*", headers: privateHeaders },
      { source: "/buka-jalan/paspor", headers: privateHeaders },
      { source: "/buka-jalan/:edition/konfirmasi", headers: privateHeaders },
      // Halaman bertoken di query string: tanpa Referer sama sekali.
      { source: "/verifikasi-email", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/masuk", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/masuk/:path*", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/api/bff/:path*", headers: privateHeaders },
      // Token berhenti langganan ada di query → tanpa Referer, tanpa cache/indeks.
      { source: "/berhenti-pengingat", headers: [...privateHeaders, { key: "Referrer-Policy", value: "no-referrer" }] },
      { source: "/api/unsubscribe", headers: privateHeaders },
    ];
  },
};

export default nextConfig;
