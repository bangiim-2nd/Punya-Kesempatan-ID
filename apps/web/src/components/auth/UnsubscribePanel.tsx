"use client";

import { useEffect, useRef, useState } from "react";
import { Alert, primaryButton } from "@/components/auth/ui";

/**
 * Konfirmasi berhenti menerima pengingat tindak lanjut. Membuka halaman (GET) TIDAK
 * memproses apa pun — pemindai tautan email tidak boleh memicu berhenti langganan.
 */
export function UnsubscribePanel() {
  // undefined = belum dibaca dari URL; null = tidak ada/tidak valid.
  const [token, setToken] = useState<string | null | undefined>(undefined);
  const [state, setState] = useState<"idle" | "busy" | "done" | "error">("idle");
  const [message, setMessage] = useState<string | null>(null);
  const status = useRef<HTMLDivElement>(null);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- sinkronisasi satu kali dari URL browser
    setToken(new URLSearchParams(window.location.search).get("t"));
  }, []);

  async function confirm() {
    if (!token) return;
    setState("busy");
    try {
      const res = await fetch(`/api/unsubscribe?t=${encodeURIComponent(token)}`, { method: "POST" });
      if (res.ok) {
        setState("done");
      } else {
        const body = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
        setMessage(body?.error?.message ?? "Permintaan gagal. Coba lagi.");
        setState("error");
      }
    } catch {
      setMessage("Tidak dapat terhubung. Periksa koneksi lalu coba lagi.");
      setState("error");
    }
    requestAnimationFrame(() => status.current?.focus());
  }

  if (token === undefined) return null;
  if (!token) return <Alert tone="error">Tautan tidak lengkap atau tidak valid.</Alert>;

  return (
    <div className="grid gap-4">
      <div ref={status} tabIndex={-1} className="outline-none" aria-live="polite">
        {state === "done" ? (
          <Alert tone="success">Kamu tidak akan menerima pengingat tindak lanjut lagi. Paspor dan rencanamu tetap tersimpan.</Alert>
        ) : null}
        {state === "error" && message ? <Alert tone="error">{message}</Alert> : null}
      </div>
      {state !== "done" ? (
        <>
          <p className="text-sm text-muted">
            Pengingat D+7, D+30, dan D+90 bersifat sukarela. Setelah berhenti, kamu tetap bisa membuka paspor dan memperbarui rencana kapan
            saja.
          </p>
          <button type="button" className={`${primaryButton} sm:w-fit`} onClick={confirm} disabled={state === "busy"}>
            {state === "busy" ? "Memproses…" : "Berhenti menerima pengingat"}
          </button>
        </>
      ) : null}
    </div>
  );
}
