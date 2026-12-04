import type { NextRequest } from "next/server";
import { forwardSessionIssuing } from "@/lib/bff/handlers";

/** POST — email-link: 202 generik; password: set cookie sesi bila berhasil. */
export function POST(req: NextRequest) {
  return forwardSessionIssuing(req, "auth/login");
}
