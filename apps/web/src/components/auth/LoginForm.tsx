"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { bffPost } from "@/lib/bff/client";
import type { LoginMethod } from "@/lib/bff/server-session";
import { Alert, Field, primaryButton, safeNext } from "./ui";

type State =
  | { kind: "idle" }
  | { kind: "submitting" }
  | { kind: "link_sent"; email: string }
  | { kind: "error"; message: string; fields: Record<string, string[]> };

export function LoginForm({ method, next }: { method: LoginMethod; next?: string }) {
  const router = useRouter();
  const [state, setState] = useState<State>({ kind: "idle" });
  const sentHeading = useRef<HTMLHeadingElement>(null);
  const busy = state.kind === "submitting";

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const email = String(form.get("email") ?? "").trim();
    const payload: Record<string, string> = { email };
    if (method === "password") payload.password = String(form.get("password") ?? "");

    setState({ kind: "submitting" });
    const res = await bffPost<{ status: string }>("auth/login", payload);

    if (!res.ok) {
      setState({ kind: "error", message: res.message, fields: res.fields });
      return;
    }
    if (res.data.status === "authenticated") {
      router.replace(safeNext(next));
      router.refresh();
      return;
    }
    setState({ kind: "link_sent", email });
    requestAnimationFrame(() => sentHeading.current?.focus());
  }

  if (state.kind === "link_sent") {
    return (
      <div className="grid gap-3" aria-live="polite">
        <h2 ref={sentHeading} tabIndex={-1} className="font-display text-xl font-bold outline-none">
          Cek email kamu
        </h2>
        <p className="text-sm text-muted">
          Jika <b className="text-ink">{state.email}</b> terdaftar, kami telah mengirim tautan masuk. Tautan berlaku 30
          menit dan hanya bisa dipakai sekali.
        </p>
        <button type="button" className="w-fit text-sm font-bold text-deep underline" onClick={() => setState({ kind: "idle" })}>
          Gunakan email lain
        </button>
      </div>
    );
  }

  const fieldError = (name: string) => (state.kind === "error" ? state.fields[name]?.[0] : undefined);

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-[15px]" aria-busy={busy}>
      {state.kind === "error" && Object.keys(state.fields).length === 0 ? <Alert tone="error">{state.message}</Alert> : null}

      <Field id="email" label="Email" type="email" autoComplete="email" inputMode="email" required maxLength={120}
        placeholder="nama@contoh.id" disabled={busy} error={fieldError("email")} />

      {method === "password" ? (
        <Field id="password" label="Kata sandi" type="password" autoComplete="current-password" required maxLength={200}
          disabled={busy} error={fieldError("password")} />
      ) : null}

      <button type="submit" className={primaryButton} disabled={busy}>
        {busy ? "Memproses…" : method === "password" ? "Masuk" : "Kirim tautan masuk"}
      </button>

      {method === "password" ? (
        <Link href="/masuk/lupa-sandi" className="text-center text-sm font-bold text-deep underline">
          Lupa atau belum punya kata sandi?
        </Link>
      ) : (
        <p className="text-center text-[11px] text-muted">Tanpa kata sandi — kami mengirim tautan sekali pakai ke email.</p>
      )}
    </form>
  );
}
