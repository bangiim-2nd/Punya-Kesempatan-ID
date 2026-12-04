"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { Alert, Field, primaryButton } from "@/components/auth/ui";
import type { Lab } from "@/lib/api/public-catalog";
import { bffPost } from "@/lib/bff/client";

type Errors = { message: string | null; fields: Record<string, string[]> };

/** Field yang punya input di form — urutan untuk fokus. */
const FIELD_ORDER = ["name", "email", "lab_code", "service_consent", "age_confirmed", "follow_up_opt_in"];

/** Error untuk field tanpa input (mis. privacy_notice_version usang) harus tetap terlihat. */
function orphanErrors(fields: Record<string, string[]>): string[] {
  return Object.entries(fields)
    .filter(([k]) => !FIELD_ORDER.includes(k))
    .map(([, v]) => v[0]);
}
const noErrors: Errors = { message: null, fields: {} };

/**
 * Formulir registrasi nyata (E04, AC02). Menggantikan simulasi P1.
 * - Validasi final di server; di sini hanya bantuan UX.
 * - Satu Idempotency-Key per isian form → retry/klik ganda tidak menggandakan.
 * - Respons selalu generik: "cek email" (tidak membocorkan akun yang sudah ada).
 * - Data minimal: nama, email, lab; persetujuan layanan ≠ tindak lanjut; atestasi ≥18.
 */
export function RegistrationForm({
  programSlug,
  labs,
  privacyNoticeVersion,
}: {
  programSlug: string;
  labs: Lab[];
  privacyNoticeVersion: string;
}) {
  const params = useSearchParams();
  const selectable = labs.filter((l) => l.availability !== "closed");
  const preselect = selectable.some((l) => l.code === params.get("lab")) ? (params.get("lab") ?? "") : "";

  const [busy, setBusy] = useState(false);
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [errors, setErrors] = useState<Errors>(noErrors);
  const idemKey = useRef<string | null>(null);
  const doneHeading = useRef<HTMLHeadingElement>(null);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const payload = {
      name: String(form.get("name") ?? "").trim(),
      email: String(form.get("email") ?? "").trim(),
      lab_code: String(form.get("lab_code") ?? ""),
      privacy_notice_version: privacyNoticeVersion,
      service_consent: form.get("service_consent") === "on",
      age_confirmed: form.get("age_confirmed") === "on",
      follow_up_opt_in: form.get("follow_up_opt_in") === "on",
    };

    idemKey.current ??= crypto.randomUUID();
    setBusy(true);
    setErrors(noErrors);
    const res = await bffPost(`registrations/${programSlug}`, payload, { idempotencyKey: idemKey.current });
    setBusy(false);

    if (!res.ok) {
      // Isian diubah setelah gagal validasi → kunci baru untuk payload baru.
      if (res.status === 422) idemKey.current = null;
      setErrors({ message: res.message, fields: res.fields });
      // Fokus ke field pertama yang invalid (a11y); bila tak ada input-nya, ke ringkasan error.
      requestAnimationFrame(() => {
        const first = FIELD_ORDER.find((f) => res.fields[f]);
        (first ? document.getElementById(first) : document.getElementById("registrasi-error"))?.focus();
      });
      return;
    }
    setSentTo(payload.email);
    requestAnimationFrame(() => doneHeading.current?.focus());
  }

  if (sentTo) {
    return (
      <div className="grid gap-3" aria-live="polite">
        <h3 ref={doneHeading} tabIndex={-1} className="font-display text-[23px] font-bold outline-none">
          Cek email kamu
        </h3>
        <p className="text-sm text-muted">
          Jika data valid, kami mengirim tautan verifikasi ke <b className="text-ink">{sentTo}</b>. Pendaftaran baru
          terkonfirmasi setelah email diverifikasi dan kuota tersedia — jika penuh, kamu masuk daftar tunggu.
        </p>
        <p className="text-xs text-muted">Tautan berlaku 30 menit. Tidak menerima email? Periksa folder spam atau kirim ulang formulir.</p>
      </div>
    );
  }

  const err = (k: string) => errors.fields[k]?.[0];

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy} aria-labelledby="form-registrasi-title">
      <h3 id="form-registrasi-title" className="font-display text-[23px] font-bold">Daftar Online Lab</h3>
      {errors.message ? (
        <div id="registrasi-error" tabIndex={-1} className="outline-none">
          <Alert tone="error">
            {orphanErrors(errors.fields).length > 0
              ? orphanErrors(errors.fields).join(" ")
              : Object.keys(errors.fields).length > 0
                ? "Periksa kembali isian yang ditandai."
                : errors.message}
          </Alert>
        </div>
      ) : null}

      <Field id="name" label="Nama" autoComplete="name" required maxLength={60} disabled={busy} error={err("name")} />
      <Field id="email" label="Email" type="email" autoComplete="email" inputMode="email" required maxLength={120}
        disabled={busy} error={err("email")} hint="Tautan verifikasi dikirim ke email ini." />

      <div className="grid gap-1.5">
        <label htmlFor="lab_code" className="text-[13px] font-bold">Pilihan breakout room</label>
        <select id="lab_code" name="lab_code" required defaultValue={preselect} key={preselect} disabled={busy}
          aria-invalid={err("lab_code") ? true : undefined} aria-describedby={err("lab_code") ? "lab_code-error" : undefined}
          className="min-h-[46px] w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2.5 aria-[invalid=true]:border-[#b42318]">
          <option value="">Pilih satu sesi</option>
          {selectable.map((l) => (
            <option key={l.code} value={l.code}>
              {l.title}{l.availability === "full" ? " — penuh, masuk daftar tunggu" : ""}
            </option>
          ))}
        </select>
        {err("lab_code") ? <small id="lab_code-error" className="text-xs font-semibold text-[#b42318]">{err("lab_code")}</small> : null}
      </div>

      <fieldset className="grid gap-2.5" disabled={busy}>
        <legend className="sr-only">Persetujuan</legend>
        <Check id="service_consent" required error={err("service_consent")}>
          Saya menyetujui pemrosesan nama, email, dan pilihan lab untuk layanan ini sesuai{" "}
          <Link href="/privasi" className="font-bold text-deep underline" target="_blank">prinsip privasi</Link>.
        </Check>
        <Check id="age_confirmed" required error={err("age_confirmed")}>
          Saya berusia 18 tahun atau lebih.
        </Check>
        <Check id="follow_up_opt_in">
          (Opsional) Saya bersedia dihubungi tim Buka Jalan lewat email untuk tindak lanjut D+7, D+30, dan D+90.
          Data tidak dibagikan ke pihak lain dan persetujuan ini bisa dicabut kapan saja.
        </Check>
      </fieldset>

      <button type="submit" className={primaryButton} disabled={busy}>
        {busy ? "Mengirim…" : "Daftar dan verifikasi email"}
      </button>
      <p className="text-center text-[11px] text-muted">
        Tidak ada syarat keanggotaan atau dukungan politik untuk mengikuti layanan.
      </p>
    </form>
  );
}

function Check({ id, required, error, children }: { id: string; required?: boolean; error?: string; children: React.ReactNode }) {
  return (
    <div className="grid gap-1">
      <label htmlFor={id} className="flex items-start gap-2.5 text-xs text-muted">
        <input id={id} name={id} type="checkbox" required={required} aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
          className="mt-0.5 size-4 flex-none accent-deep" />
        <span>{children}</span>
      </label>
      {error ? <small id={`${id}-error`} className="pl-6 text-xs font-semibold text-[#b42318]">{error}</small> : null}
    </div>
  );
}
