import type { InputHTMLAttributes, ReactNode } from 'react';

export type SharedProps = {
    staff: { name: string; roles: { role: string; scope_type: string; scope_id: string | null }[]; mfa_passed: boolean } | null;
    flash: { success: string | null; error: string | null };
};

export const primaryButton =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-[11px] bg-orange px-5 py-2.5 font-extrabold text-ink hover:bg-[#ff874b] disabled:cursor-not-allowed disabled:opacity-60';

export const secondaryButton =
    'inline-flex min-h-10 items-center justify-center rounded-[11px] border border-line bg-paper px-4 py-2 text-sm font-bold hover:border-orange disabled:opacity-60';

export function Field({ id, label, error, hint, ...input }: { id: string; label: string; error?: string; hint?: string } & InputHTMLAttributes<HTMLInputElement>) {
    const describedBy = [hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(' ') || undefined;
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
                className="min-h-[44px] w-full rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2 aria-[invalid=true]:border-[#b42318]"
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

export function Alert({ tone, children }: { tone: 'error' | 'success' | 'info'; children: ReactNode }) {
    const styles = {
        error: 'border-[#f3c1bb] bg-[#fdecea] text-[#8a1c12]',
        success: 'border-[#bfe3cd] bg-[#e3f3e9] text-[#14533f]',
        info: 'border-[#ecd5c1] bg-[#fff6eb] text-[#6c4228]',
    }[tone];
    return (
        <p role={tone === 'error' ? 'alert' : 'status'} className={`rounded-[9px] border px-3 py-2.5 text-sm ${styles}`}>
            {children}
        </p>
    );
}

/** Kartu sederhana untuk halaman auth staf. */
export function AuthCard({ title, children }: { title: string; children: ReactNode }) {
    return (
        <main id="main" className="mx-auto w-[min(440px,calc(100%-28px))] py-12">
            <div className="grid gap-4 rounded-[18px] border border-line bg-paper p-6">
                <p className="text-[11px] font-extrabold tracking-[1.7px] text-deep uppercase">Admin Center · Buka Jalan</p>
                <h1 tabIndex={-1} className="text-2xl font-extrabold tracking-tight outline-none">
                    {title}
                </h1>
                {children}
            </div>
        </main>
    );
}

/** Tanggal/jam dalam WIB untuk tampilan staf. */
export function formatWib(iso: string | null): string {
    if (!iso) return '—';
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(iso)) + ' WIB';
}

/** ISO UTC → nilai input datetime-local dalam WIB. */
export function toWibInput(iso: string | null): string {
    if (!iso) return '';
    const d = new Date(new Date(iso).getTime() + 7 * 3600 * 1000);
    return d.toISOString().slice(0, 16);
}

export function Card({ children, title }: { children: ReactNode; title?: string }) {
    return (
        <section className="grid gap-3 rounded-[18px] border border-line bg-paper p-5">
            {title ? <h2 className="text-lg font-extrabold">{title}</h2> : null}
            {children}
        </section>
    );
}

export function EmptyState({ children }: { children: ReactNode }) {
    return <p className="rounded-[12px] border border-dashed border-line px-4 py-6 text-center text-sm text-muted">{children}</p>;
}

export const selectClass = 'min-h-[44px] rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2';
