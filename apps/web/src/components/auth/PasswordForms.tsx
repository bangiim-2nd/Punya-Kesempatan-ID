"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { bffPost } from "@/lib/bff/client";
import { Alert, Field, primaryButton } from "./ui";
import { useUrlToken } from "./useUrlToken";

type Errors = { message: string | null; fields: Record<string, string[]> };
const noErrors: Errors = { message: null, fields: {} };

/** Mode password: minta tautan atur/lupa sandi. Respons selalu generik. */
export function ForgotPasswordForm() {
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [errors, setErrors] = useState<Errors>(noErrors);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setBusy(true);
    setErrors(noErrors);
    const res = await bffPost("auth/password/forgot", { email: String(new FormData(e.currentTarget).get("email") ?? "").trim() });
    setBusy(false);
    if (!res.ok) return setErrors({ message: res.message, fields: res.fields });
    setSent(true);
  }

  if (sent) {
    return (
      <Alert tone="success">
        Jika email tersebut terdaftar, kami telah mengirim tautan untuk mengatur kata sandi. Tautan berlaku 30 menit.
      </Alert>
    );
  }

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy}>
      {errors.message && !Object.keys(errors.fields).length ? <Alert tone="error">{errors.message}</Alert> : null}
      <Field id="email" label="Email" type="email" autoComplete="email" required maxLength={120} disabled={busy}
        error={errors.fields.email?.[0]} />
      <button type="submit" className={primaryButton} disabled={busy}>
        {busy ? "Mengirim…" : "Kirim tautan"}
      </button>
    </form>
  );
}

/** Mode password: atur sandi dari tautan email (token sekali pakai). */
export function ResetPasswordForm({ minLength }: { minLength: number }) {
  const router = useRouter();
  const { token, ready } = useUrlToken();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Errors>(noErrors);

  if (!ready) return <p className="text-sm text-muted" role="status">Menyiapkan…</p>;
  if (!token) {
    return (
      <div className="grid gap-3">
        <Alert tone="error">Tautan tidak lengkap atau tidak valid.</Alert>
        <Link href="/masuk/lupa-sandi" className="text-sm font-bold text-deep underline">Minta tautan baru</Link>
      </div>
    );
  }

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const password = String(form.get("password") ?? "");
    if (password !== String(form.get("password_confirmation") ?? "")) {
      return setErrors({ message: null, fields: { password_confirmation: ["Konfirmasi kata sandi tidak sama."] } });
    }
    setBusy(true);
    setErrors(noErrors);
    const res = await bffPost("auth/password/reset", { token, password });
    if (!res.ok) {
      setBusy(false);
      return setErrors({ message: res.message, fields: res.fields });
    }
    router.replace("/buka-jalan/paspor");
    router.refresh();
  }

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy}>
      {errors.message && !Object.keys(errors.fields).length ? <Alert tone="error">{errors.message}</Alert> : null}
      <Field id="password" label="Kata sandi baru" type="password" autoComplete="new-password" required minLength={minLength}
        maxLength={200} hint={`Minimal ${minLength} karakter, berisi huruf dan angka.`} disabled={busy}
        error={errors.fields.password?.[0]} />
      <Field id="password_confirmation" label="Ulangi kata sandi" type="password" autoComplete="new-password" required
        maxLength={200} disabled={busy} error={errors.fields.password_confirmation?.[0]} />
      <button type="submit" className={primaryButton} disabled={busy}>
        {busy ? "Menyimpan…" : "Simpan kata sandi"}
      </button>
    </form>
  );
}

/** Mode password: atur sandi pertama kali / ganti sandi (sudah masuk). */
export function SetPasswordForm({ hasPassword, minLength }: { hasPassword: boolean; minLength: number }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [errors, setErrors] = useState<Errors>(noErrors);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const payload = {
      current_password: hasPassword ? String(form.get("current_password") ?? "") : undefined,
      password: String(form.get("new_password") ?? ""),
      password_confirmation: String(form.get("new_password_confirmation") ?? ""),
    };
    setBusy(true);
    setErrors(noErrors);
    const res = await bffPost("me/password", payload);
    setBusy(false);
    if (!res.ok) return setErrors({ message: res.message, fields: res.fields });
    setDone(true);
    router.refresh();
  }

  if (done) return <Alert tone="success">Kata sandi tersimpan.</Alert>;

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy}>
      {errors.message && !Object.keys(errors.fields).length ? <Alert tone="error">{errors.message}</Alert> : null}
      {hasPassword ? (
        <Field id="current_password" label="Kata sandi saat ini" type="password" autoComplete="current-password"
          required disabled={busy} error={errors.fields.current_password?.[0]} />
      ) : null}
      <Field id="new_password" label="Kata sandi baru" type="password" autoComplete="new-password" required
        minLength={minLength} hint={`Minimal ${minLength} karakter, berisi huruf dan angka.`} disabled={busy}
        error={errors.fields.password?.[0]} />
      <Field id="new_password_confirmation" label="Ulangi kata sandi" type="password" autoComplete="new-password"
        required disabled={busy} error={errors.fields.password_confirmation?.[0]} />
      <button type="submit" className={primaryButton} disabled={busy}>
        {busy ? "Menyimpan…" : hasPassword ? "Ganti kata sandi" : "Atur kata sandi"}
      </button>
    </form>
  );
}
