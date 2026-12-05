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

export type PassportPath = "career" | "skill" | "business" | "access" | "social_project";

export type PassportMission = {
  code: "explore" | "connect" | "start";
  stamp_label: "Explorer" | "Connector" | "Starter";
  awarded: boolean;
  awarded_at: string | null;
  claimable_by_participant: boolean;
};

export type PassportView = {
  id: string;
  registration_id: string;
  program: { slug: string; title: string; starts_at: string | null };
  lab: { code: string; title: string };
  selected_path: PassportPath | null;
  path_updated_at: string | null;
  progress: { stamps: number; total: 3; percent: 0 | 33 | 67 | 100 };
  missions: PassportMission[];
};

/**
 * Paspor aktif terbaru milik pengguna (owner + registrasi confirmed + paspor active).
 * "anon" = tidak masuk; "none" = belum punya paspor aktif. Melempar bila backend mati.
 */
export async function getMyPassport(): Promise<{ state: "anon" } | { state: "none" } | { state: "ok"; passport: PassportView }> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) return { state: "anon" };

  const list = await backendFetch("me/passports", { sessionToken: token });
  if (list.status === 401) return { state: "anon" };
  if (!list.ok) throw new Error(`me/passports: ${list.status}`);

  const rows = ((await list.json()) as { data: { id: string }[] }).data;
  if (rows.length === 0) return { state: "none" };

  const res = await backendFetch(`me/passports/${rows[0].id}`, { sessionToken: token });
  if (res.status === 401) return { state: "anon" };
  if (res.status === 404) return { state: "none" };
  if (!res.ok) throw new Error(`me/passports/{id}: ${res.status}`);

  return { state: "ok", passport: ((await res.json()) as { data: PassportView }).data };
}

export type PlanProgressStatus = "not_started" | "in_progress" | "blocked" | "self_reported_done" | "verified" | "needs_revision";

export type ActionPlanView = {
  id: string;
  version: number;
  status: "active" | "superseded";
  goal: string;
  barrier: string | null;
  action: string;
  due_date: string | null;
  support_needed: string | null;
  progress_status: PlanProgressStatus;
  created_at: string | null;
  updates: {
    id: string;
    reported_status: "in_progress" | "blocked" | "self_reported_done";
    note: string | null;
    submitted_at: string;
    review: { decision: "verified" | "needs_revision" | "revoked"; reason: string | null } | null;
  }[];
};

export type FollowUpView = {
  id: string;
  checkpoint_days: 7 | 30 | 90;
  due_at: string;
  status: "scheduled" | "responded" | "skipped" | "opted_out";
  is_due: boolean;
};

async function getOwned<T>(path: string): Promise<T | null> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) return null;
  const res = await backendFetch(path, { sessionToken: token });
  if (res.status === 401 || res.status === 404) return null;
  if (!res.ok) throw new Error(`${path}: ${res.status}`);
  return ((await res.json()) as { data: T }).data;
}

/** Semua versi rencana (terbaru dulu). */
export function getActionPlans(passportId: string): Promise<ActionPlanView[] | null> {
  return getOwned<ActionPlanView[]>(`me/passports/${passportId}/action-plans`);
}

/** Checkpoint D+7/30/90. */
export function getFollowUps(passportId: string): Promise<FollowUpView[] | null> {
  return getOwned<FollowUpView[]>(`me/passports/${passportId}/follow-ups`);
}

export type CheckInQuestion = {
  label: string;
  type: "single" | "multi" | "text";
  required: boolean;
  options?: Record<string, string>;
  max?: number;
};

export type CheckInView = {
  schema: { version: string; questions: Record<string, CheckInQuestion> };
  answers: Record<string, string | string[] | null> | null;
  submitted_at: string | null;
  updated_at: string | null;
};

/** Opportunity Check-In (asesmen sukarela) untuk registrasi milik pengguna. */
export function getCheckIn(registrationId: string): Promise<CheckInView | null> {
  return getOwned<CheckInView>(`me/registrations/${registrationId}/assessment`);
}

export type DeletionRequestView = { status: "pending" | "completed" | "rejected"; requested_at: string } | null;

/** Status permintaan penghapusan data terakhir (ADR-019). */
export async function getDeletionRequest(): Promise<DeletionRequestView> {
  return (await getOwned<DeletionRequestView>("me/deletion-request")) ?? null;
}
