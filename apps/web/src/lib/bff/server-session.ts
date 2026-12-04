import { cacheLife } from "next/cache";
import { cookies } from "next/headers";
import { backendFetch } from "./backend";
import { backendUrl, SESSION_COOKIE } from "./config";

export type Me = {
  name: string;
  email: string;
  email_verified: boolean;
  login_method: LoginMethod;
  has_password: boolean;
};

export type Consent = {
  purpose: "service" | "follow_up" | "research_aggregate";
  policy_version: string;
  granted_at: string;
  withdrawn_at: string | null;
  active: boolean;
};

export type LoginMethod = "email_link" | "password";

/**
 * Pengguna yang sedang masuk (Server Components). Membaca cookie → wajib dipanggil
 * di dalam <Suspense> (Cache Components). null = tidak masuk / sesi tidak berlaku.
 * Melempar bila backend tidak dapat dihubungi (ditangani sebagai state error).
 */
export async function getCurrentUser(): Promise<{ me: Me; consents: Consent[] } | null> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) return null;

  const meRes = await backendFetch("me", { sessionToken: token });
  if (meRes.status === 401) return null;
  if (!meRes.ok) throw new Error(`me: ${meRes.status}`);

  const consentRes = await backendFetch("me/consents", { sessionToken: token });
  const consents = consentRes.ok ? ((await consentRes.json()) as { data: Consent[] }).data : [];

  return { me: ((await meRes.json()) as { data: Me }).data, consents };
}

/** Mekanisme login aktif (publik, di-cache singkat). Default aman: email_link. */
export async function getLoginMethod(): Promise<{ method: LoginMethod; minLength: number; privacyNoticeVersion: string }> {
  "use cache";
  cacheLife("minutes");

  try {
    const res = await fetch(`${backendUrl()}/api/v1/auth/config`, {
      headers: { Accept: "application/json" },
      signal: AbortSignal.timeout(5000),
    });
    if (!res.ok) throw new Error(String(res.status));
    const body = (await res.json()) as {
      data: { login_method: LoginMethod; password_min_length: number; privacy_notice_version: string };
    };
    return {
      method: body.data.login_method,
      minLength: body.data.password_min_length,
      privacyNoticeVersion: body.data.privacy_notice_version,
    };
  } catch {
    throw new Error("auth-config-unavailable");
  }
}

export type MyRegistration = {
  id: string;
  program_slug: string;
  program_title: string;
  lab_code: string;
  lab_title: string;
  status: "pending_verification" | "confirmed" | "waitlisted" | "expired" | "cancelled";
  confirmed_at: string | null;
  passport_id: string | null;
  can_cancel: boolean;
};

/** Registrasi milik pengguna yang masuk. null = tidak masuk. Melempar bila backend mati. */
export async function getMyRegistrations(): Promise<MyRegistration[] | null> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) return null;

  const res = await backendFetch("me/registrations", { sessionToken: token });
  if (res.status === 401) return null;
  if (!res.ok) throw new Error(`me/registrations: ${res.status}`);
  return ((await res.json()) as { data: MyRegistration[] }).data;
}

/** Joining info (Zoom) — backend hanya memberi untuk owner + confirmed + sudah dirilis (AC05). */
export async function getJoiningInfo(registrationId: string): Promise<{ available: boolean; joining_info: string | null } | null> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token || !/^[0-9A-Za-z]{26}$/.test(registrationId)) return null;

  const res = await backendFetch(`me/registrations/${registrationId}/joining-info`, { sessionToken: token });
  if (!res.ok) return null;
  return ((await res.json()) as { data: { available: boolean; joining_info: string | null } }).data;
}
