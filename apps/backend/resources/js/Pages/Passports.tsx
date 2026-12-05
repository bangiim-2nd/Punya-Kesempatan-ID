import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Stamp = { code: 'explore' | 'connect' | 'start'; id: string | null; awarded_at: string | null; revoked: boolean; reason: string | null };
type Row = { id: string; name: string; lab: string; path: string | null; plan: { version: number; progress_status: string } | null; stamps: Stamp[] };
type Props = {
    programs: { id: string; title: string; labs: { id: string; title: string }[] }[];
    filters: { program: string; lab: string | null; stamp: string | null };
    reasons: Record<string, string>;
    rows: Row[];
};

const STAMP: Record<Stamp['code'], string> = { explore: 'Explore', connect: 'Connect', start: 'Start' };
const PLAN: Record<string, string> = {
    not_started: 'Belum dimulai',
    in_progress: 'Berjalan',
    blocked: 'Terkendala',
    self_reported_done: 'Selesai (menunggu review)',
    verified: 'Terverifikasi',
    needs_revision: 'Perlu perbaikan',
};

/** Passport & Progress (§14). Tidak ada "beri stempel" (AC07); hanya cabut beralasan. */
export default function Passports({ programs, filters, reasons, rows }: Props) {
    const program = programs.find((p) => p.id === filters.program) ?? programs[0];

    function apply(next: Partial<Props['filters']>) {
        const merged = { ...filters, ...next };
        router.get('/admin/paspor', Object.fromEntries(Object.entries(merged).filter(([, v]) => v)) as Record<string, string>, { preserveState: false });
    }

    return (
        <AdminLayout title="Paspor & progres">
            <Card>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <FilterSelect id="program" label="Program" value={filters.program} onChange={(v) => apply({ program: v, lab: null })}>
                        {programs.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.title}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect id="lab" label="Lab" value={filters.lab ?? ''} onChange={(v) => apply({ lab: v || null })}>
                        <option value="">Semua lab</option>
                        {program?.labs.map((l) => (
                            <option key={l.id} value={l.id}>
                                {l.title}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect id="stamp" label="Stempel aktif" value={filters.stamp ?? ''} onChange={(v) => apply({ stamp: v || null })}>
                        <option value="">Semua</option>
                        <option value="explore">Punya Explore</option>
                        <option value="connect">Punya Connect</option>
                        <option value="start">Punya Start</option>
                        <option value="none">Belum ada stempel</option>
                    </FilterSelect>
                </div>
                <p className="text-xs text-muted">
                    Stempel hanya terbit dari aktivitas sah (pilih jalur, konfirmasi fasilitator, rencana tersimpan). Koreksi = pencabutan beralasan
                    yang tercatat di jejak audit.
                </p>
            </Card>

            <Card title={`Paspor aktif (${rows.length})`}>
                {rows.length === 0 ? (
                    <EmptyState>Tidak ada paspor untuk filter ini.</EmptyState>
                ) : (
                    <ul className="grid gap-2">
                        {rows.map((r) => (
                            <li key={r.id} className="grid gap-2 rounded-[12px] border border-line p-3">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <b>{r.name}</b>
                                    <span className="text-xs text-muted">
                                        {r.lab} · jalur {r.path ?? '—'} · rencana {r.plan ? `v${r.plan.version} (${PLAN[r.plan.progress_status] ?? r.plan.progress_status})` : '—'}
                                    </span>
                                </div>
                                <ul className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    {r.stamps.map((s) => (
                                        <StampCell key={s.code} stamp={s} reasons={reasons} />
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}

function StampCell({ stamp: s, reasons }: { stamp: Stamp; reasons: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');
    const active = s.awarded_at !== null && !s.revoked;

    return (
        <li className="grid gap-1 rounded-[10px] bg-cream p-2 text-sm">
            <span className="font-bold">{STAMP[s.code]}</span>
            <span className="text-xs text-muted">
                {s.awarded_at === null ? 'Belum terbit' : s.revoked ? `Dicabut (${reasons[s.reason ?? ''] ?? s.reason})` : `Terbit ${formatWib(s.awarded_at)}`}
            </span>
            {active && s.id && !open ? (
                <button type="button" className="w-fit text-xs font-bold text-deep underline" onClick={() => setOpen(true)}>
                    Cabut…
                </button>
            ) : null}
            {open && s.id ? (
                <form
                    className="grid gap-1.5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(`/admin/paspor/stempel/${s.id}/cabut`, { reason_code: reason }, { preserveScroll: true, onSuccess: () => setOpen(false) });
                    }}
                >
                    <label htmlFor={`revoke-${s.id}`} className="text-xs font-bold">
                        Alasan
                    </label>
                    <select id={`revoke-${s.id}`} className={selectClass} value={reason} onChange={(e) => setReason(e.target.value)}>
                        {Object.entries(reasons).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <div className="flex gap-2">
                        <button type="submit" className={primaryButton}>
                            Cabut
                        </button>
                        <button type="button" className={secondaryButton} onClick={() => setOpen(false)}>
                            Tutup
                        </button>
                    </div>
                </form>
            ) : null}
        </li>
    );
}

function FilterSelect({ id, label, value, onChange, children }: { id: string; label: string; value: string; onChange: (v: string) => void; children: React.ReactNode }) {
    return (
        <div className="grid gap-1.5">
            <label htmlFor={id} className="text-[13px] font-bold">
                {label}
            </label>
            <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
                {children}
            </select>
        </div>
    );
}
