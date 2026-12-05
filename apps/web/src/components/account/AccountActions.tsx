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

/**
 * Permintaan penghapusan data (ADR-019). Diproses tim sebagai anonimisasi; sampai diproses
 * akun tetap bisa dipakai. Konfirmasi eksplisit (checkbox) — tidak ada penghapusan instan.
 */
export function DeletionRequestForm({ status }: { status: { status: "pending" | "completed" | "rejected"; requested_at: string } | null }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (status?.status === "pending") {
    return (
      <p role="status" className="text-sm">
        Permintaan penghapusan sudah kami terima dan sedang diproses tim. Akunmu tetap bisa dipakai sampai diproses.
      </p>
    );
  }

  async function submit() {
    setBusy(true);
    setError(null);
    const res = await bffPost("me/deletion-request", { confirm });
    setBusy(false);
    if (!res.ok) return setError(res.fields.confirm?.[0] ?? res.message);
    router.refresh();
  }

  return (
    <div className="grid gap-2" aria-busy={busy}>
      <p className="text-sm text-muted">
        Kami akan menghapus nama, email, rencana, dan catatanmu, mencabut semua persetujuan, serta membatalkan pendaftaran yang masih
        aktif. Catatan kegiatan yang tersisa (mis. kehadiran) dipisahkan dari identitasmu dan hanya dipakai untuk laporan agregat.
        Salinan di cadangan sistem ikut terhapus setelah masa simpan cadangan (14 hari). Proses ini tidak dapat dibatalkan.
      </p>
      {status?.status === "rejected" ? <Alert tone="info">Permintaan sebelumnya tidak dapat diproses. Kamu bisa mengajukan lagi atau hubungi tim.</Alert> : null}
      {error ? <Alert tone="error">{error}</Alert> : null}
      <label className="flex items-start gap-2 text-sm">
        <input type="checkbox" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} disabled={busy} className="mt-0.5 size-4 accent-deep" />
        Saya mengerti dan ingin data saya dihapus.
      </label>
      <button type="button" onClick={submit} disabled={busy || !confirm} className={`${secondaryButton} w-fit`}>
        {busy ? "Mengirim…" : "Ajukan penghapusan data"}
      </button>
    </div>
  );
}
