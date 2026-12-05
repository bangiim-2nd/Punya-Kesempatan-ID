import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, formatWib, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';

type Props = {
    programs: { id: string; title: string; labs: { id: string; title: string }[] }[];
    filters: { program: string; lab: string | null; status: string | null };
    rows: { id: string; name: string; email: string; lab: string; status: string; created_at: string | null }[];
};

const STATUS: Record<string, string> = {
    confirmed: 'Terkonfirmasi',
    waitlisted: 'Daftar tunggu',
    pending_verification: 'Menunggu verifikasi',
    cancelled: 'Dibatalkan',
    expired: 'Kedaluwarsa',
};

/** Daftar registrasi (§14). Email disamarkan; tanpa ekspor di halaman ini. */
export default function Registrations({ programs, filters, rows }: Props) {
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
            <Card title={`Registrasi (${rows.length})`}>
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
                                    <th scope="col" className="py-2">Terdaftar</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.id} className="border-b border-line last:border-0">
                                        <td className="py-2 pr-3 font-bold">{r.name}</td>
                                        <td className="py-2 pr-3 text-muted">{r.email}</td>
                                        <td className="py-2 pr-3">{r.lab}</td>
                                        <td className="py-2 pr-3">{STATUS[r.status] ?? r.status}</td>
                                        <td className="py-2">{formatWib(r.created_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </AdminLayout>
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
