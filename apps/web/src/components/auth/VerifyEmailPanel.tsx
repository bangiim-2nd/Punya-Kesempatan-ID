"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { bffPost } from "@/lib/bff/client";
import { Alert, primaryButton, safeNext } from "./ui";
import { useUrlToken } from "./useUrlToken";

/**
 * GET halaman ini TIDAK mengonsumsi token (email scanner/preview aman, §16).
 * Token baru dipakai saat pengguna menekan tombol → POST via BFF.
 */
export function VerifyEmailPanel() {
  const router = useRouter();
  const { token, ready } = useUrlToken();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!ready) {
    return <p className="text-sm text-muted" role="status">Menyiapkan…</p>;
  }

  if (!token) {
    return (
      <div className="grid gap-3">
        <Alert tone="error">Tautan tidak lengkap atau tidak valid.</Alert>
        <Link href="/masuk" className="text-sm font-bold text-deep underline">Minta tautan baru</Link>
      </div>
    );
  }

  async function confirm() {
    setBusy(true);
    setError(null);
    const res = await bffPost<{ status: string; needs_password?: boolean; next_path?: string }>("auth/verify", { token });
    if (!res.ok) {
      setBusy(false);
      setError(res.message);
      return;
    }
    // Verifikasi pendaftaran → halaman status program; selain itu paspor. Tetap divalidasi safeNext.
    router.replace(res.data.needs_password ? "/buka-jalan/paspor/saya?atur-sandi=1" : safeNext(res.data.next_path));
    router.refresh();
  }

  return (
    <div className="grid gap-[15px]" aria-busy={busy}>
      <p className="text-sm text-muted">Tekan tombol di bawah untuk mengonfirmasi email dan masuk ke akunmu.</p>
      {error ? (
        <>
          <Alert tone="error">{error}</Alert>
          <Link href="/masuk" className="text-sm font-bold text-deep underline">Minta tautan baru</Link>
        </>
      ) : (
        <button type="button" onClick={confirm} disabled={busy} className={primaryButton}>
          {busy ? "Memverifikasi…" : "Konfirmasi dan masuk"}
        </button>
      )}
    </div>
  );
}
