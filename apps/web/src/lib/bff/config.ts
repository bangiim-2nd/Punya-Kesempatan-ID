/**
 * Konfigurasi BFF (server-only). Tidak ada nilai di sini yang boleh berprefix
 * NEXT_PUBLIC_ — secret dan URL internal tidak pernah ke bundle browser (ADR-003).
 */

/**
 * Production: prefix `__Host-` (wajib Secure, Path=/, tanpa Domain) mencegah cookie
 * ditimpa subdomain. Dev (http) memakai nama biasa karena tidak Secure.
 */
export const SESSION_COOKIE = process.env.NODE_ENV === "production" ? "__Host-bj_sid" : "bj_sid";

export function backendUrl(): string {
  const url = process.env.BACKEND_INTERNAL_URL;
  if (!url) throw new Error("BACKEND_INTERNAL_URL belum diatur.");
  return url.replace(/\/+$/, "");
}

export function bffSecret(): string {
  const secret = process.env.BFF_SERVICE_SECRET;
  if (!secret || secret.length < 32 || secret.startsWith("change-me")) {
    throw new Error("BFF_SERVICE_SECRET belum diatur dengan benar (min. 32 karakter).");
  }
  return secret;
}

/** Origin portal yang sah untuk pemeriksaan CSRF. */
export function siteOrigin(): string {
  return new URL(process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").origin;
}

export function isProduction(): boolean {
  return process.env.NODE_ENV === "production";
}
