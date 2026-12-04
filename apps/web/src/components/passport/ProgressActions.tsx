"use client";

import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { Alert, primaryButton, secondaryButton } from "@/components/auth/ui";
import { bffPost } from "@/lib/bff/client";
import type { ActionPlanView, FollowUpView } from "@/lib/bff/server-session";

const REPORT_OPTIONS = [
  { value: "in_progress", label: "Sedang berjalan" },
  { value: "blocked", label: "Terkendala" },
  { value: "self_reported_done", label: "Sudah selesai (laporan sendiri)" },
] as const;

/**
 * Laporan kemajuan (self-report). "Selesai" menunggu review petugas — tidak otomatis
 * terverifikasi (AC08).
 */
export function ProgressReportForm({ planId }: { planId: string }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const key = useRef<string | null>(null);
  const live = useRef<HTMLDivElement>(null);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget; // simpan sebelum await (currentTarget null setelahnya)
    const f = new FormData(form);
    const status = f.get("reported_status");
    if (!status) return setMsg({ tone: "error", text: "Pilih status kemajuan." });
    const note = String(f.get("note") ?? "").trim();

    key.current ??= crypto.randomUUID();
    setBusy(true);
    const res = await bffPost(`me/action-plans/${planId}/progress`, { reported_status: status, note: note || null }, { idempotencyKey: key.current });
    setBusy(false);
    // Galat jaringan → pertahankan kunci agar coba-ulang tidak menggandakan laporan (QA M6).
    if (!res.ok && res.status === 0) return setMsg({ tone: "error", text: res.message });
    key.current = null;
    if (!res.ok) return setMsg({ tone: "error", text: res.message });

    setMsg({
      tone: "success",
      text: status === "self_reported_done" ? "Tercatat sebagai selesai menurut laporanmu — menunggu review petugas." : "Kemajuan tercatat.",
    });
    form.reset();
    router.refresh();
    requestAnimationFrame(() => live.current?.focus());
  }

  return (
    <form onSubmit={onSubmit} className="grid gap-3" aria-busy={busy}>
      <fieldset className="grid gap-2" disabled={busy}>
        <legend className="mb-1 text-[13px] font-bold">Bagaimana kemajuanmu?</legend>
        {REPORT_OPTIONS.map((o) => (
          <label key={o.value} className="flex items-center gap-2.5 text-sm">
            <input type="radio" name="reported_status" value={o.value} className="size-4 accent-deep" />
            {o.label}
          </label>
        ))}
      </fieldset>
      <div className="grid gap-1.5">
        <label htmlFor="progress-note" className="text-[13px] font-bold">Catatan singkat (opsional)</label>
        <textarea id="progress-note" name="note" rows={2} maxLength={500} disabled={busy}
          className="w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2.5" />
        <small className="text-[11px] text-muted">Tanpa data pribadi sensitif.</small>
      </div>
      <div ref={live} tabIndex={-1} className="outline-none" aria-live="polite">
        {msg ? <Alert tone={msg.tone}>{msg.text}</Alert> : null}
      </div>
      <button type="submit" className={`${primaryButton} sm:w-fit`} disabled={busy}>
        {busy ? "Menyimpan…" : "Simpan kemajuan"}
      </button>
    </form>
  );
}

/** Salin rencana ke clipboard — lokal di perangkat, tidak dikirim ke mana pun (P2 #copy-plan). */
export function CopyPlanButton({ plan }: { plan: ActionPlanView }) {
  const [copied, setCopied] = useState<boolean | null>(null);

  async function copy() {
    const text = [
      `Tujuan: ${plan.goal}`,
      `Tindakan: ${plan.action}`,
      plan.barrier ? `Hambatan: ${plan.barrier}` : null,
      plan.due_date ? `Target: ${plan.due_date}` : null,
    ].filter(Boolean).join("\n");
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
    } catch {
      setCopied(false);
    }
  }

  return (
    <div className="grid gap-1">
      <button type="button" onClick={copy} className={`${secondaryButton} w-fit`}>Salin rencana</button>
      <span aria-live="polite" className="text-xs text-muted">
        {copied === true ? "Rencana disalin." : copied === false ? "Tidak dapat menyalin otomatis — salin manual teks di atas." : ""}
      </span>
    </div>
  );
}

const CHECKPOINT_OPTIONS = [
  { value: "in_progress", label: "Sedang berjalan" },
  { value: "blocked", label: "Terkendala" },
  { value: "self_reported_done", label: "Sudah selesai" },
  { value: "skip", label: "Lewati" },
] as const;

/** Respons sukarela pada checkpoint yang sudah jatuh tempo. */
export function FollowUpRespond({ followUp, hasPlan }: { followUp: FollowUpView; hasPlan: boolean }) {
  const router = useRouter();
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const key = useRef<string | null>(null);

  async function send(status: string) {
    key.current ??= crypto.randomUUID();
    setBusy(status);
    setError(null);
    const res = await bffPost(`me/follow-ups/${followUp.id}/responses`, { status }, { idempotencyKey: key.current });
    setBusy(null);
    key.current = null;
    if (!res.ok) return setError(res.message);
    router.refresh();
  }

  return (
    <div className="grid gap-2">
      <div role="group" aria-label={`Respons D+${followUp.checkpoint_days}`} className="flex flex-wrap gap-2">
        {CHECKPOINT_OPTIONS.filter((o) => hasPlan || o.value === "skip").map((o) => (
          <button key={o.value} type="button" onClick={() => send(o.value)} disabled={busy !== null}
            className={`${secondaryButton} min-h-10 px-3 text-xs`}>
            {busy === o.value ? "…" : o.label}
          </button>
        ))}
      </div>
      {!hasPlan ? <small className="text-xs text-muted">Simpan rencana dulu untuk melaporkan kemajuan.</small> : null}
      {error ? <Alert tone="error">{error}</Alert> : null}
    </div>
  );
}
