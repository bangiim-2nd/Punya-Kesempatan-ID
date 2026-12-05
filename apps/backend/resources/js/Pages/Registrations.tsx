import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Row = { id: string; name: string; email: string; lab: string; status: string; waitlist_position: number | null; created_at: string | null };
type Props = {
    programs: { id: string; title: string; labs: { id: string; title: string }[] }[];
    filters: { program: string; lab: string | null; status: string | null };
    programPublished: boolean;
    cancelReasons: Record<string, string>;
    waitlistByLab: Record<string, number>;
    limited: boolean;
    rows: Row[];
};

const STATUS: Record<string, string> = {
    confirmed: 'Terkonfirmasi',
    waitlisted: 'Daftar tunggu',
    pending_verification: 'Menunggu verifikasi',
    cancelled: 'Dibatalkan',
    expired: 'Kedaluwarsa',
};

/** Registrasi (§14): filter, waitlist, pembatalan beralasan, ekspor terbatas tanpa email. */
export default function Registrations({ programs, filters, programPublished, cancelReasons, waitlistByLab, limited, rows }: Props) {
    const program = programs.find((p) => p.id === filters.program) ?? programs[0];

    function apply(next: Partial<Props['filters']>) {
        const merged = { ...filters, ...next };
        router.get(
            '/admin/registrasi',
            Object.fromEntries(Object.entries(merged).filter(([, v]) => v)),
            { preserveState: false },
        );
    }

    return (
        <AdminLayout title="Registrasi">
            <Card>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <Select id="program" label="Program" value={filters.program} onChange={(v) => apply({ program: v, lab: null })}>
                        {programs.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.title}
                            </option>
                        ))}
                    </Select>
                    <Select id="lab" label="Lab" value={filters.lab ?? ''} onChange={(v) => apply({ lab: v || null })}>
                        <option value="">Semua lab</option>
                        {program?.labs.map((l) => (
                            <option key={l.id} value={l.id}>
                                {l.title}
                            </option>
                        ))}
                    </Select>
                    <Select id="status" label="Status" value={filters.status ?? ''} onChange={(v) => apply({ status: v || null })}>
                        <option value="">Semua status</option>
                        {Object.entries(STATUS).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </Select>
                </div>
            </Card>
            <Card>
                <div className="flex flex-wrap items-center gap-2">
                    <a
                        href={`/admin/registrasi/ekspor?${new URLSearchParams(Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) as Record<string, string>).toString()}`}
                        className={secondaryButton}
                    >
                        Ekspor CSV (tanpa email)
                    </a>
                    {program?.labs
                        .filter((l) => (waitlistByLab[l.id] ?? 0) > 0)
                        .map((l) => (
                            <button
                                key={l.id}
                                type="button"
                                className={secondaryButton}
                                disabled={!programPublished}
                                onClick={() => router.post(`/admin/lab/${l.id}/promosi`, {}, { preserveScroll: true })}
                            >
                                Promosikan daftar tunggu {l.title} ({waitlistByLab[l.id]})
                            </button>
                        ))}
                </div>
                <p className="text-xs text-muted">
                    Ekspor untuk keperluan operasional (mis. daftar hadir), tercatat di jejak audit. Promosi mengikuti urutan daftar tunggu dan
                    kapasitas lab.
                </p>
            </Card>
            <Card title={`Registrasi (${rows.length}${limited ? '+' : ''})`}>
                {limited ? <p className="text-xs text-muted">Layar menampilkan 500 baris pertama; ekspor CSV memuat semua baris sesuai filter.</p> : null}
                {rows.length === 0 ? (
                    <EmptyState>Tidak ada registrasi untuk filter ini.</EmptyState>
                ) : (
                    <div className="min-w-0 overflow-x-auto rounded-[9px] focus-visible:outline-2 focus-visible:outline-orange" tabIndex={0} role="region" aria-label="Tabel registrasi">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-line text-xs text-muted">
                                    <th scope="col" className="py-2 pr-3">Nama</th>
                                    <th scope="col" className="py-2 pr-3">Email</th>
                                    <th scope="col" className="py-2 pr-3">Lab</th>
                                    <th scope="col" className="py-2 pr-3">Status</th>
                                    <th scope="col" className="py-2 pr-3">Terdaftar</th>
                                    <th scope="col" className="py-2">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <RegistrationRow key={r.id} row={r} reasons={cancelReasons} />
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </AdminLayout>
    );
}

function RegistrationRow({ row: r, reasons }: { row: Row; reasons: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');
    const cancellable = ['confirmed', 'waitlisted', 'pending_verification'].includes(r.status);

    return (
        <tr className="border-b border-line align-top last:border-0">
            <td className="py-2 pr-3 font-bold">{r.name}</td>
            <td className="py-2 pr-3 text-muted">{r.email}</td>
            <td className="py-2 pr-3">{r.lab}</td>
            <td className="py-2 pr-3">
                {STATUS[r.status] ?? r.status}
                {r.waitlist_position ? <span className="text-muted"> · urutan {r.waitlist_position}</span> : null}
            </td>
            <td className="py-2 pr-3">{formatWib(r.created_at)}</td>
            <td className="py-2">
                {cancellable && !open ? (
                    <button type="button" className="text-sm font-bold text-deep underline" onClick={() => setOpen(true)}>
                        Batalkan…
                    </button>
                ) : null}
                {open ? (
                    <form
                        className="grid min-w-48 gap-1.5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`/admin/registrasi/${r.id}/batal`, { reason_code: reason }, { preserveScroll: true, onSuccess: () => setOpen(false) });
                        }}
                    >
                        <label htmlFor={`reason-${r.id}`} className="text-xs font-bold">
                            Alasan
                        </label>
                        <select id={`reason-${r.id}`} className={selectClass} value={reason} onChange={(e) => setReason(e.target.value)}>
                            {Object.entries(reasons).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                        <div className="flex gap-2">
                            <button type="submit" className={primaryButton}>
                                Batalkan
                            </button>
                            <button type="button" className={secondaryButton} onClick={() => setOpen(false)}>
                                Tutup
                            </button>
                        </div>
                    </form>
                ) : null}
            </td>
        </tr>
    );
}

function Select({ id, label, value, onChange, children }: { id: string; label: string; value: string; onChange: (v: string) => void; children: React.ReactNode }) {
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
