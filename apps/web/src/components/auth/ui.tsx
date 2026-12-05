import type { InputHTMLAttributes, ReactNode } from "react";

export const primaryButton =
  "inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-[11px] bg-orange px-5 py-3 font-extrabold text-ink hover:bg-[#FF7B40] disabled:cursor-not-allowed disabled:opacity-60";

export const secondaryButton =
  "inline-flex min-h-11 items-center justify-center rounded-[11px] border border-line bg-paper px-4 py-2.5 text-sm font-bold hover:border-orange disabled:cursor-not-allowed disabled:opacity-60";

export function Field({
  id,
  label,
  hint,
  error,
  ...input
}: { id: string; label: string; hint?: string; error?: string } & InputHTMLAttributes<HTMLInputElement>) {
  const describedBy = [hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(" ") || undefined;
  return (
    <div className="grid gap-1.5">
      <label htmlFor={id} className="text-[13px] font-bold">
        {label}
      </label>
      <input
        id={id}
        name={id}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        className="min-h-[46px] w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2.5 text-ink placeholder:text-[#777d84] aria-[invalid=true]:border-[#b42318]"
        {...input}
      />
      {hint ? (
        <small id={`${id}-hint`} className="text-[11px] text-muted">
          {hint}
        </small>
      ) : null}
      {error ? (
        <small id={`${id}-error`} className="text-xs font-semibold text-[#b42318]">
          {error}
        </small>
      ) : null}
    </div>
  );
}

/** Pesan status/error yang diumumkan pembaca layar. */
export function Alert({ tone, children }: { tone: "error" | "info" | "success"; children: ReactNode }) {
  const styles = {
    error: "border-[#f3c1bb] bg-[#fdecea] text-[#8a1c12]",
    info: "border-[#ecd5c1] bg-[#fff6eb] text-[#6c4228]",
    success: "border-[#bfe3cd] bg-[#e3f3e9] text-[#14533f]",
  }[tone];
  return (
    <p role={tone === "error" ? "alert" : "status"} className={`rounded-[9px] border px-3 py-2.5 text-sm ${styles}`}>
      {children}
    </p>
  );
}

export function AuthCard({ eyebrow, title, children }: { eyebrow: string; title: string; children: ReactNode }) {
  return (
    <div className="mx-auto w-[min(480px,calc(100%-28px))] py-10 sm:py-16">
      <div className="grid gap-[15px] rounded-[18px] border border-line bg-paper p-[18px] sm:p-[26px]">
        <p className="text-[11px] font-extrabold uppercase tracking-[1.7px] text-deep">{eyebrow}</p>
        <h1 tabIndex={-1} className="font-display text-[26px] font-extrabold leading-tight tracking-[-0.035em] outline-none">
          {title}
        </h1>
        {children}
      </div>
    </div>
  );
}

/**
 * Hanya izinkan redirect ke path internal (cegah open redirect).
 * Browser membuang tab/newline dan menganggap "\" sebagai "/", sehingga "/\t/evil"
 * menjadi "//evil". Tolak karakter kontrol & backslash, lalu resolve terhadap origin
 * dummy dan pastikan origin tidak berubah.
 */
export function safeNext(next: string | null | undefined, fallback = "/buka-jalan/paspor"): string {
  if (!next || !next.startsWith("/") || /[\u0000-\u001F\u007F\\]/.test(next)) return fallback;
  try {
    const base = "https://portal.invalid";
    const url = new URL(next, base);
    if (url.origin !== base) return fallback;
    return url.pathname + url.search + url.hash;
  } catch {
    return fallback;
  }
}
