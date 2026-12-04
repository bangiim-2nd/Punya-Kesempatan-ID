import type { NextRequest } from "next/server";
import { logout } from "@/lib/bff/handlers";

export function POST(req: NextRequest) {
  return logout(req);
}
