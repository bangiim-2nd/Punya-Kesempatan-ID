import type { NextRequest } from "next/server";
import { backendFetch, clientIpOf } from "@/lib/bff/backend";

/**
 * Berhenti menerima pengingat tindak lanjut (RFC 8058 one-click, AC11).
 * - Klien email memanggil `POST /api/unsubscribe?t=…` dengan body `List-Unsubscribe=One-Click`
 *   (tanpa Origin/cookie) → tidak memakai pemeriksaan CSRF BFF: token HMAC adalah satu-satunya
 *   otorisasi dan hanya bisa menarik consent follow_up (tidak membuka akun/data).
 * - Halaman /berhenti-pengingat memanggil endpoint yang sama dari tombol konfirmasi.
 * - GET tidak didukung: pemindai tautan email tidak boleh memicu berhenti langganan.
 */
const TOKEN = /^[0-9a-z]{26}\.[0-9a-f]{64}$/;

export async function POST(req: NextRequest) {
  const token = req.nextUrl.searchParams.get("t") ?? "";
  if (!TOKEN.test(token)) {
    return Response.json({ error: { code: "INVALID_TOKEN", message: "Tautan berhenti langganan tidak valid." } }, { status: 400, headers: noStore });
  }

  let res: Response;
  try {
    res = await backendFetch("unsubscribe/follow-up", { method: "POST", body: { token }, clientIp: clientIpOf(req) });
  } catch {
    return Response.json({ error: { code: "UNAVAILABLE", message: "Layanan sedang tidak tersedia. Coba lagi." } }, { status: 503, headers: noStore });
  }

  if (!res.ok) {
    const status = res.status === 429 ? 429 : 400;
    return Response.json({ error: { code: status === 429 ? "RATE_LIMITED" : "INVALID_TOKEN", message: "Tautan berhenti langganan tidak valid." } }, { status, headers: noStore });
  }
  return Response.json({ data: { status: "unsubscribed" } }, { headers: noStore });
}

const noStore = { "Cache-Control": "no-store, max-age=0", "X-Robots-Tag": "noindex, nofollow" };
