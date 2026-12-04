import type { NextRequest } from "next/server";
import { forwardSessionIssuing } from "@/lib/bff/handlers";

/** POST {token} — konsumsi token sekali pakai; sesi disimpan di cookie HttpOnly. */
export function POST(req: NextRequest) {
  return forwardSessionIssuing(req, "auth/verify-email");
}
