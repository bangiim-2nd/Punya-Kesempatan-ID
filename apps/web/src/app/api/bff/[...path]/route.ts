import type { NextRequest } from "next/server";
import { proxyMe } from "@/lib/bff/handlers";

type Ctx = { params: Promise<{ path: string[] }> };

/** Proxy ber-sesi untuk `me/*` saja (allowlist di handlers.ts). */
async function handle(req: NextRequest, { params }: Ctx) {
  const { path } = await params;
  return proxyMe(req, path);
}

export { handle as GET, handle as POST, handle as PUT };
