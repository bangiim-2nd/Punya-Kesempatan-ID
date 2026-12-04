"use client";

import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Alert, secondaryButton } from "@/components/auth/ui";
import { bffPost } from "@/lib/bff/client";

/** Pembatalan dua langkah (hindari salah klik); Idempotency-Key per niat batal. */
export function CancelRegistrationButton({ registrationId, wasConfirmed }: { registrationId: string; wasConfirmed: boolean }) {
  const router = useRouter();
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const key = useRef<string | null>(null);
  const noButton = useRef<HTMLButtonElement>(null);

  // Tombol pemicu di-unmount saat dialog dibuka → pindahkan fokus agar tidak jatuh ke body.
  useEffect(() => {
    if (confirming) noButton.current?.focus();
  }, [confirming]);

  async function cancel() {
    key.current ??= crypto.randomUUID();
    setBusy(true);
    setError(null);
    const res = await bffPost(`me/registrations/${registrationId}/cancel`, {}, { idempotencyKey: key.current });
    setBusy(false);
    if (!res.ok) return setError(res.message);
    router.refresh();
  }

  if (!confirming) {
    return (
      <button type="button" className={`${secondaryButton} w-fit`} onClick={() => setConfirming(true)}>
        Batalkan pendaftaran
      </button>
    );
  }

  return (
    <div role="group" aria-labelledby={`cancel-q-${registrationId}`} className="grid gap-2 rounded-[12px] border border-[#f3c1bb] bg-[#fdecea] p-3">
      <p id={`cancel-q-${registrationId}`} className="text-sm text-[#8a1c12]">
        Yakin membatalkan?{wasConfirmed ? " Tempatmu akan diberikan ke peserta daftar tunggu dan tidak dapat dikembalikan." : ""}
      </p>
      {error ? <Alert tone="error">{error}</Alert> : null}
      <div className="flex flex-wrap gap-2">
        <button type="button" onClick={cancel} disabled={busy}
          className="inline-flex min-h-11 items-center rounded-[11px] bg-[#b42318] px-4 text-sm font-bold text-white disabled:opacity-60">
          {busy ? "Membatalkan…" : "Ya, batalkan"}
        </button>
        <button ref={noButton} type="button" onClick={() => setConfirming(false)} disabled={busy} className={secondaryButton}>
          Tidak jadi
        </button>
      </div>
    </div>
  );
}
