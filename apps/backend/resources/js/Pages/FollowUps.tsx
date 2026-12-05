import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, formatWib, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';

type Row = {
    id: string;
    name: string;
    lab: string;
    lab_id: string;
    checkpoint: number;
    due_at: string;
    status: 'scheduled' | 'overdue' | 'responded' | 'skipped' | 'opted_out';
    plan: { version: number; progress_status: string; barrier: string | null } | null;
    contact_consent: boolean;
    pic: string | null;
    pic_id: string | null;
};
type Props = {
    filters: { checkpoint: string | null; status: string | null; mine: boolean };
    officers: { id: string; name: string }[];
    summary: { checkpoint: number; scheduled: number; overdue: number; responded: number; skipped: number }[];
    rows: Row[];
};

const STATUS: Record<Row['status'], { text: string; tone: string }> = {
    scheduled: { text: 'Terjadwal', tone: 'bg-cream text-muted' },
    overdue: { text: 'Lewat tenggat', tone: 'bg-[#fdecea] text-[#8a1c12]' },
    responded: { text: 'Ditanggapi', tone: 'bg-[#e3f3e9] text-[#14533f]' },
    skipped: { text: 'Dilewati peserta', tone: 'bg-cream text-muted' },
    opted_out: { text: 'Berhenti (opt-out)', tone: 'bg-cream text-muted' },
};

const PLAN: Record<string, string> = {
    not_started: 'Belum dimulai',
    in_progress: 'Berjalan',
    blocked: 'Terkendala',
    self_reported_done: 'Selesai (menunggu review)',
    verified: 'Terverifikasi',
    needs_revision: 'Perlu perbaikan',
};

/** Follow-up D+7/30/90 (§14). Tanpa kontak peserta; hubungi hanya lewat kanal resmi yang disetujui. */
export default function FollowUps({ filters, officers, summary, rows }: Props) {
    function apply(next: Partial<Props['filters']>) {
        const merged = { ...filters, ...next };
        router.get(
            '/admin/tindak-lanjut',
            Object.fromEntries(Object.entries(merged).filter(([, v]) => v)) as Record<string, string>,
            { preserveState: false },
        );
    }

    function assign(row: Row, assignedTo: string) {
        router.put(`/admin/tindak-lanjut/${row.id}/pic`, { assigned_to: assignedTo || null }, { preserveScroll: true });
    }

    return (
        <AdminLayout title="Tindak lanjut D+7/30/90">
            <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                {summary.map((s) => (
                    <Card key={s.checkpoint} title={`D+${s.checkpoint}`}>
                        <dl className="grid grid-cols-2 gap-1 text-sm">
                            <dt className="text-muted">Terjadwal</dt>
                            <dd className="text-right tabular-nums">{s.scheduled}</dd>
                            <dt className="text-muted">Lewat tenggat</dt>
                            <dd className="text-right font-bold tabular-nums">{s.overdue}</dd>
                            <dt className="text-muted">Ditanggapi</dt>
                            <dd className="text-right tabular-nums">{s.responded}</dd>
                            <dt className="text-muted">Dilewati/opt-out</dt>
                            <dd className="text-right tabular-nums">{s.skipped}</dd>
                        </dl>
                    </Card>
                ))}
            </div>

            <Card>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
                    <div className="grid gap-1.5">
                        <label htmlFor="checkpoint" className="text-[13px] font-bold">
                            Checkpoint
                        </label>
                        <select id="checkpoint" className={selectClass} value={filters.checkpoint ?? ''} onChange={(e) => apply({ checkpoint: e.target.value || null })}>
                            <option value="">Semua</option>
                            <option value="7">D+7</option>
                            <option value="30">D+30</option>
                            <option value="90">D+90</option>
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <label htmlFor="status" className="text-[13px] font-bold">
                            Status
                        </label>
                        <select id="status" className={selectClass} value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || null })}>
                            <option value="">Semua</option>
                            {Object.entries(STATUS).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v.text}
                                </option>
                            ))}
                        </select>
                    </div>
                    <label className="flex min-h-11 items-center gap-2 text-sm font-bold">
                        <input type="checkbox" checked={filters.mine} onChange={(e) => apply({ mine: e.target.checked })} className="size-4" />
                        Hanya PIC saya
                    </label>
                </div>
            </Card>

            <Card title={`Checkpoint (${rows.length})`}>
                <p className="text-xs text-muted">
                    Tenggat mengikuti jadwal D+N dari tanggal kegiatan (WIB). Hubungi peserta hanya bila ada persetujuan kontak; kontak tidak
                    ditampilkan di sini.
                </p>
                {rows.length === 0 ? (
                    <EmptyState>Tidak ada checkpoint untuk filter ini.</EmptyState>
                ) : (
                    <ul className="grid gap-2">
                        {rows.map((r) => (
                            <li key={r.id} className="grid gap-2 rounded-[12px] border border-line p-3 md:grid-cols-[1fr_auto] md:items-start">
                                <div className="grid gap-1">
                                    <p className="flex flex-wrap items-center gap-2">
                                        <b>{r.name}</b>
                                        <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${STATUS[r.status].tone}`}>{STATUS[r.status].text}</span>
                                        {!r.contact_consent ? <span className="text-xs text-muted">· tanpa persetujuan kontak</span> : null}
                                    </p>
                                    <p className="text-xs text-muted">
                                        {r.lab} · D+{r.checkpoint} · tenggat {formatWib(r.due_at)}
                                    </p>
                                    <p className="text-sm">
                                        Rencana: {r.plan ? `v${r.plan.version} · ${PLAN[r.plan.progress_status] ?? r.plan.progress_status}` : 'belum ada'}
                                    </p>
                                    {r.plan?.barrier ? <p className="text-sm">Hambatan: {r.plan.barrier}</p> : null}
                                </div>
                                <div className="grid gap-1.5 md:w-56">
                                    <label htmlFor={`pic-${r.id}`} className="text-[13px] font-bold">
                                        PIC
                                    </label>
                                    <select id={`pic-${r.id}`} className={selectClass} value={r.pic_id ?? ''} onChange={(e) => assign(r, e.target.value)}>
                                        <option value="">Belum ditentukan</option>
                                        {officers.map((o) => (
                                            <option key={o.id} value={o.id}>
                                                {o.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}
