import type { NextRequest } from "next/server";
import { forwardSessionIssuing } from "@/lib/bff/handlers";

export function POST(req: NextRequest) {
  return forwardSessionIssuing(req, "auth/password/reset");
}
