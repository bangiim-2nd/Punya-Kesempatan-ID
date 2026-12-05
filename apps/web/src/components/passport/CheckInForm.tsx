"use client";

import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { Alert, primaryButton } from "@/components/auth/ui";
import { bffPost } from "@/lib/bff/client";
import type { CheckInView } from "@/lib/bff/server-session";

type Errors = { message: string | null; fields: Record<string, string[]> };

/**
 * Opportunity Check-In (D2 §A): asesmen SUKARELA — membantu fasilitator menyiapkan layanan.
 * Pilihan tertutup + satu teks pendek opsional. Hasil hanya dipakai agregat untuk evaluasi.
 */
export function CheckInForm({ registrationId, checkIn }: { registrationId: string; checkIn: CheckInView }) {
  const router = useRouter();
  const q = checkIn.schema.questions;
  const prev = checkIn.answers ?? {};
  const [support, setSupport] = useState<string[]>(Array.isArray(prev.support) ? prev.support : []);
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState(false);
  const [errors, setErrors] = useState<Errors>({ message: null, fields: {} });
  const key = useRef<string | null>(null);
  const status = useRef<HTMLDivElement>(null);
  const maxSupport = q.support?.max ?? 3;

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const step = String(f.get("january_step") ?? "").trim();
    const answers = {
      opportunity: f.get("opportunity"),
      barrier: f.get("barrier"),
      support,
      january_step: step === "" ? null : step,
    };

    key.current ??= crypto.randomUUID();
    setBusy(true);
    setErrors({ message: null, fields: {} });
    const res = await bffPost(`me/registrations/${registrationId}/assessments`, { answers }, { idempotencyKey: key.current });
    setBusy(false);

    if (!res.ok) {
      if (res.status !== 0) key.current = null;
      setErrors({ message: res.message, fields: res.fields });
      requestAnimationFrame(() => status.current?.focus());
      return;
    }
    key.current = null;
    setSaved(true);
    router.refresh();
    requestAnimationFrame(() => status.current?.focus());
  }

  const err = (k: string) => errors.fields[`answers.${k}`]?.[0] ?? errors.fields[`answers.${k}.0`]?.[0];
  const hasFieldErrors = Object.keys(errors.fields).length > 0;

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-5" aria-busy={busy} aria-labelledby="checkin-title">
      <div ref={status} tabIndex={-1} className="outline-none" aria-live="polite">
        {saved ? <Alert tone="success">Terima kasih! Jawabanmu tersimpan dan bisa diubah kapan saja.</Alert> : null}
        {errors.message ? <Alert tone="error">{hasFieldErrors ? "Periksa kembali isian yang ditandai." : errors.message}</Alert> : null}
      </div>

      {(["opportunity", "barrier"] as const).map((name) =>
        q[name] ? (
          <fieldset key={name} className="grid gap-2" aria-describedby={err(name) ? `${name}-error` : undefined}>
            <legend className="mb-1 font-bold">{q[name].label}</legend>
            {Object.entries(q[name].options ?? {}).map(([code, label]) => (
              <label key={code} className="flex min-h-11 items-center gap-2.5 rounded-[11px] border border-line bg-paper px-3 text-sm has-[:checked]:border-orange">
                <input type="radio" name={name} value={code} defaultChecked={prev[name] === code} required disabled={busy} className="size-4 accent-deep" />
                {label}
              </label>
            ))}
            {err(name) ? <small id={`${name}-error`} className="text-xs font-semibold text-[#b42318]">{err(name)}</small> : null}
          </fieldset>
        ) : null,
      )}

      {q.support ? (
        <fieldset className="grid gap-2" aria-describedby={`support-hint${err("support") ? " support-error" : ""}`}>
          <legend className="mb-1 font-bold">{q.support.label}</legend>
          <small id="support-hint" className="text-xs text-muted">
            Terpilih {support.length} dari maksimal {maxSupport}.
          </small>
          {Object.entries(q.support.options ?? {}).map(([code, label]) => {
            const checked = support.includes(code);
            return (
              <label key={code} className="flex min-h-11 items-center gap-2.5 rounded-[11px] border border-line bg-paper px-3 text-sm has-[:checked]:border-orange">
                <input
                  type="checkbox"
                  value={code}
                  checked={checked}
                  disabled={busy || (!checked && support.length >= maxSupport)}
                  onChange={(e) => setSupport((s) => (e.target.checked ? [...s, code] : s.filter((x) => x !== code)))}
                  className="size-4 accent-deep"
                />
                {label}
              </label>
            );
          })}
          {err("support") ? <small id="support-error" className="text-xs font-semibold text-[#b42318]">{err("support")}</small> : null}
        </fieldset>
      ) : null}

      {q.january_step ? (
        <div className="grid gap-1.5">
          <label htmlFor="january_step" className="font-bold">{q.january_step.label}</label>
          <textarea
            id="january_step"
            name="january_step"
            rows={2}
            maxLength={q.january_step.max ?? 160}
            defaultValue={typeof prev.january_step === "string" ? prev.january_step : undefined}
            disabled={busy}
            aria-invalid={err("january_step") ? true : undefined}
            aria-describedby={`january_step-hint${err("january_step") ? " january_step-error" : ""}`}
            className="w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2.5 text-ink aria-[invalid=true]:border-[#b42318]"
          />
          <small id="january_step-hint" className="text-xs text-muted">Jangan tulis NIK, nomor HP, atau alamat.</small>{/* bj-guardrail-ignore: peringatan agar TIDAK menulis data sensitif */}
          {err("january_step") ? <small id="january_step-error" className="text-xs font-semibold text-[#b42318]">{err("january_step")}</small> : null}
        </div>
      ) : null}

      <button type="submit" className={`${primaryButton} sm:w-fit`} disabled={busy}>
        {busy ? "Menyimpan…" : checkIn.submitted_at ? "Perbarui jawaban" : "Kirim check-in"}
      </button>
    </form>
  );
}
