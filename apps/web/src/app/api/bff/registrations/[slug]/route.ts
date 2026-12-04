import type { NextRequest } from "next/server";
import { bffError } from "@/lib/bff/backend";
import { forwardPublicMutation } from "@/lib/bff/handlers";

type Ctx = { params: Promise<{ slug: string }> };

/** POST — pendaftaran publik (202 generik). Idempotency-Key dari form diteruskan. */
export async function POST(req: NextRequest, { params }: Ctx) {
  const { slug } = await params;
  if (!/^[a-z0-9-]{1,60}$/.test(slug)) return bffError(404, "NOT_FOUND", "Program tidak ditemukan.");

  return forwardPublicMutation(req, `programs/${slug}/registrations`);
}
