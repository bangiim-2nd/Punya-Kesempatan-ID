import type { NextRequest } from "next/server";
import { forwardPublicMutation } from "@/lib/bff/handlers";

export function POST(req: NextRequest) {
  return forwardPublicMutation(req, "auth/password/forgot");
}
