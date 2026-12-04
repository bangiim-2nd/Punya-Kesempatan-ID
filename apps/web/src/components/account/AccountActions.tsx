"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Alert, secondaryButton } from "@/components/auth/ui";
import { bffPost } from "@/lib/bff/client";

export function LogoutButton() {
  const router = useRouter();
  const [busy, setBusy] = useState(false);

  async function logout() {
    setBusy(true);
    await bffPost("auth/logout");
    // Bersihkan cache router klien agar halaman pribadi tidak tampil dari cache (perangkat bersama).
    router.replace("/masuk");
    router.refresh();
  }

  return (
    <button type="button" onClick={logout} disabled={busy} className={secondaryButton}>
      {busy ? "Keluar…" : "Keluar"}
    </button>
  );
}

/**
 * Consent tindak lanjut — sukarela, terpisah dari syarat layanan (§16).
 * Mencabut menghentikan pengingat D+7/30/90 (E06).
 */
export function FollowUpConsentToggle({ active, policyVersion }: { active: boolean; policyVersion: string }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function toggle() {
    setBusy(true);
    setError(null);
    const res = active
      ? await bffPost("me/consents/follow_up/withdraw")
      : await bffPost("me/consents", { purpose: "follow_up", policy_version: policyVersion });
    setBusy(false);
    if (!res.ok) return setError(res.message);
    router.refresh();
  }

  return (
    <div className="grid gap-2" aria-busy={busy}>
      <p className="text-sm">
        Status: <b>{active ? "Bersedia dihubungi untuk tindak lanjut" : "Tidak menerima tindak lanjut"}</b>
      </p>
      <p className="text-xs text-muted">
        Tindak lanjut D+7, D+30, dan D+90 bersifat sukarela dan tidak memengaruhi akses layanan.
      </p>
      {error ? <Alert tone="error">{error}</Alert> : null}
      <button type="button" onClick={toggle} disabled={busy} className={`${secondaryButton} w-fit`}>
        {busy ? "Menyimpan…" : active ? "Berhenti menerima tindak lanjut" : "Bersedia menerima tindak lanjut"}
      </button>
    </div>
  );
}
