import type { NextResponse } from "next/server";
import { isProduction, SESSION_COOKIE } from "./config";

/**
 * Cookie sesi opaque: HttpOnly; Secure (production); SameSite=Lax; Path=/.
 * Nilainya hanya dibaca server (BFF/Server Components) — tidak pernah oleh JS browser.
 */
export function setSessionCookie(res: NextResponse, token: string, expiresAtIso: string): void {
  res.cookies.set({
    name: SESSION_COOKIE,
    value: token,
    httpOnly: true,
    secure: isProduction(),
    sameSite: "lax",
    path: "/",
    expires: new Date(expiresAtIso),
  });
}

export function clearSessionCookie(res: NextResponse): void {
  res.cookies.set({
    name: SESSION_COOKIE,
    value: "",
    httpOnly: true,
    secure: isProduction(),
    sameSite: "lax",
    path: "/",
    maxAge: 0,
  });
}
