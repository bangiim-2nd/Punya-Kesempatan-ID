"use client";

/**
 * Pemanggil BFF dari browser. Hanya same-origin; cookie HttpOnly dikirim otomatis.
 * Tidak pernah menyimpan token/data pribadi di localStorage/sessionStorage (§13).
 */
export type BffResult<T> =
  | { ok: true; status: number; data: T }
  | { ok: false; status: number; code: string; message: string; fields: Record<string, string[]> };

export async function bffPost<T = Record<string, unknown>>(
  path: string,
  body: unknown = {},
  opts: { idempotencyKey?: string } = {},
): Promise<BffResult<T>> {
  const headers: Record<string, string> = { "Content-Type": "application/json", Accept: "application/json" };
  // Kunci yang SAMA dipakai ulang saat retry form yang sama → server tidak memproses ganda.
  if (opts.idempotencyKey) headers["Idempotency-Key"] = opts.idempotencyKey;

  let res: Response;
  try {
    res = await fetch(`/api/bff/${path}`, {
      method: "POST",
      headers,
      credentials: "same-origin",
      body: JSON.stringify(body),
    });
  } catch {
    return { ok: false, status: 0, code: "NETWORK", message: "Koneksi terputus. Periksa internet lalu coba lagi.", fields: {} };
  }

  const json = (await res.json().catch(() => ({}))) as {
    data?: T;
    error?: { code?: string; message?: string; fields?: Record<string, string[]> };
  };

  if (res.ok) return { ok: true, status: res.status, data: (json.data ?? {}) as T };

  return {
    ok: false,
    status: res.status,
    code: json.error?.code ?? "ERROR",
    message:
      res.status === 429
        ? "Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi."
        : (json.error?.message ?? "Terjadi kesalahan. Coba lagi."),
    fields: json.error?.fields ?? {},
  };
}

/** PUT same-origin ke BFF (mis. memilih jalur paspor). */
export async function bffPut<T = Record<string, unknown>>(path: string, body: unknown): Promise<BffResult<T>> {
  let res: Response;
  try {
    res = await fetch(`/api/bff/${path}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      credentials: "same-origin",
      body: JSON.stringify(body),
    });
  } catch {
    return { ok: false, status: 0, code: "NETWORK", message: "Koneksi terputus. Periksa internet lalu coba lagi.", fields: {} };
  }

  const json = (await res.json().catch(() => ({}))) as {
    data?: T;
    error?: { code?: string; message?: string; fields?: Record<string, string[]> };
  };
  if (res.ok) return { ok: true, status: res.status, data: (json.data ?? {}) as T };

  return {
    ok: false,
    status: res.status,
    code: json.error?.code ?? "ERROR",
    message: json.error?.fields?.selected_path?.[0] ?? json.error?.message ?? "Terjadi kesalahan. Coba lagi.",
    fields: json.error?.fields ?? {},
  };
}
