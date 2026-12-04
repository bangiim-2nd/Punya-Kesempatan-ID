/**
 * CSRF untuk mutasi berbasis cookie (Blueprint §5).
 * Lapisan: cookie SameSite=Lax + body JSON (memaksa preflight lintas origin) +
 * pemeriksaan Origin/Sec-Fetch-Site di sini. Request tanpa bukti same-origin ditolak.
 */
export function isSameOriginRequest(req: Request, allowedOrigin: string): boolean {
  const origin = req.headers.get("origin");
  if (origin !== null) return origin === allowedOrigin;

  // Sebagian browser tidak mengirim Origin pada same-origin; gunakan Fetch Metadata.
  return req.headers.get("sec-fetch-site") === "same-origin";
}

export function isJsonRequest(req: Request): boolean {
  return (req.headers.get("content-type") ?? "").toLowerCase().startsWith("application/json");
}
