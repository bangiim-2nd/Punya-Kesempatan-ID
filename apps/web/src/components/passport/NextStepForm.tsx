"use client";

import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { Alert, Field, primaryButton } from "@/components/auth/ui";
import { bffPost } from "@/lib/bff/client";
import type { ActionPlanView } from "@/lib/bff/server-session";

type Errors = { message: string | null; fields: Record<string, string[]> };
const ORDER = ["goal", "action", "barrier", "due_date", "support_needed"];

/**
 * My Next Step (§8.4). Menyimpan = versi baru (revisi tidak menimpa; verifikasi lama
 * tidak diwarisi). goal & action wajib; lainnya opsional. Target 7 hari dianjurkan.
 */
export function NextStepForm({
  passportId,
  current,
  suggestedDue,
}: {
  passportId: string;
  current: ActionPlanView | null;
  /** YYYY-MM-DD (WIB) +7 hari — dihitung di server (render harus murni). */
  suggestedDue: string;
}) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Errors>({ message: null, fields: {} });
  const [saved, setSaved] = useState(false);
  const key = useRef<string | null>(null);
  const status = useRef<HTMLDivElement>(null);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const val = (k: string) => {
      const v = String(f.get(k) ?? "").trim();
      return v === "" ? null : v;
    };
    const payload = { goal: val("goal"), action: val("action"), barrier: val("barrier"), due_date: val("due_date"), support_needed: val("support_needed") };

    key.current ??= crypto.randomUUID();
    setBusy(true);
    setErrors({ message: null, fields: {} });
    const res = await bffPost(`me/passports/${passportId}/action-plans`, payload, { idempotencyKey: key.current });
    setBusy(false);

    if (!res.ok) {
      // Kunci baru untuk kiriman berikutnya kecuali galat jaringan (QA M6).
      if (res.status !== 0) key.current = null;
      setErrors({ message: res.message, fields: res.fields });
      requestAnimationFrame(() => {
        const first = ORDER.find((k) => res.fields[k]);
        (first ? document.getElementById(first) : status.current)?.focus();
      });
      return;
    }

    key.current = null;
    setSaved(true);
    router.refresh();
    requestAnimationFrame(() => status.current?.focus());
  }

  const err = (k: string) => errors.fields[k]?.[0];

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy} aria-labelledby="nextstep-form-title">
      <h2 id="nextstep-form-title" className="font-display text-xl font-bold">
        {current ? `Revisi rencana (akan menjadi versi ${current.version + 1})` : "My Next Step — rencana 7 hari"}
      </h2>
      <div ref={status} tabIndex={-1} className="outline-none" aria-live="polite">
        {saved ? <Alert tone="success">Rencana tersimpan. Stempel Starter tercatat di paspormu.</Alert> : null}
        {errors.message && !Object.keys(errors.fields).length ? <Alert tone="error">{errors.message}</Alert> : null}
      </div>

      <Field id="goal" label="Tujuan" required maxLength={120} defaultValue={current?.goal} disabled={busy}
        placeholder="Contoh: membuat portofolio" error={err("goal")} />
      <TextArea id="action" label="Satu tindakan berikutnya" required maxLength={240} defaultValue={current?.action}
        disabled={busy} placeholder="Contoh: menyusun satu contoh karya" error={err("action")} />
      <TextArea id="barrier" label="Hambatan (opsional)" maxLength={240} defaultValue={current?.barrier ?? undefined}
        disabled={busy} placeholder="Contoh: belum tahu formatnya" error={err("barrier")} />
      <Field id="due_date" label="Target tanggal (opsional)" type="date" defaultValue={current?.due_date ?? suggestedDue}
        disabled={busy} hint="Dianjurkan dalam 7 hari, tidak wajib." error={err("due_date")} />
      <TextArea id="support_needed" label="Bantuan yang dibutuhkan (opsional)" maxLength={240}
        defaultValue={current?.support_needed ?? undefined} disabled={busy} error={err("support_needed")} />

      <p className="text-xs text-muted">
        Jangan tulis NIK, nomor HP, alamat, atau informasi sensitif lain. Rencana hanya terlihat olehmu dan petugas tindak lanjut{" "}{/* bj-guardrail-ignore: teks peringatan agar TIDAK menulis data sensitif */}
        programmu.
      </p>
      <button type="submit" className={`${primaryButton} sm:w-fit`} disabled={busy}>
        {busy ? "Menyimpan…" : current ? "Simpan sebagai versi baru" : "Simpan rencana"}
      </button>
    </form>
  );
}

function TextArea({
  id, label, error, ...rest
}: { id: string; label: string; error?: string } & React.TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return (
    <div className="grid gap-1.5">
      <label htmlFor={id} className="text-[13px] font-bold">{label}</label>
      <textarea id={id} name={id} rows={3} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-error` : undefined}
        className="w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2.5 text-ink placeholder:text-[#777d84] aria-[invalid=true]:border-[#b42318]"
        {...rest} />
      {error ? <small id={`${id}-error`} className="text-xs font-semibold text-[#b42318]">{error}</small> : null}
    </div>
  );
}
