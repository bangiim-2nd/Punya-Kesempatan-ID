import AdminLayout from '@/Components/AdminLayout';
import { Card, Field, formatWib, primaryButton, secondaryButton, selectClass, toWibInput } from '@/Components/ui';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Agenda = {
    id: string;
    title: string;
    description: string | null;
    starts_at: string | null;
    duration_minutes: number | null;
    confirmation_status: 'tentative' | 'confirmed';
    sort_order: number;
};

type Lab = { id: string; title: string; status: string; capacity: number; counts: Record<string, number> };
type Program = {
    id: string;
    slug: string;
    title: string;
    status: string;
    is_demo: boolean;
    starts_at: string | null;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    registration_state: string;
    joining_info_set: boolean;
    joining_info_released_at: string | null;
    labs: Lab[];
    agenda: Agenda[];
};

const STATE_LABEL: Record<string, string> = { open: 'Pendaftaran dibuka', not_open: 'Belum dibuka', closed: 'Ditutup' };

export default function Programs({ programs }: { programs: Program[] }) {
    return (
        <AdminLayout title="Program & Lab">
            {programs.map((p) => (
                <div key={p.id} className="grid gap-4">
                    <ProgramForm program={p} />
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                        {p.labs.map((l) => (
                            <LabForm key={l.id} lab={l} />
                        ))}
                    </div>
                    <AgendaEditor program={p} />
                </div>
            ))}
        </AdminLayout>
    );
}

function ProgramForm({ program }: { program: Program }) {
    const form = useForm({
        status: program.status,
        registration_opens_at: toWibInput(program.registration_opens_at),
        registration_closes_at: toWibInput(program.registration_closes_at),
        joining_info: '',
        release_joining_info: program.joining_info_released_at !== null,
    });

    return (
        <Card title={program.title}>
            <p className="text-xs text-muted">
                /{program.slug} · {STATE_LABEL[program.registration_state] ?? program.registration_state}
                {program.is_demo ? ' · Label demo aktif' : ''} · Mulai {formatWib(program.starts_at)}
            </p>
            <form
                className="grid grid-cols-1 gap-3 md:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        ...d,
                        registration_opens_at: d.registration_opens_at || null,
                        registration_closes_at: d.registration_closes_at || null,
                        joining_info: d.joining_info || null,
                    }));
                    form.put(`/admin/program/${program.id}`, { preserveScroll: true, onSuccess: () => form.setData('joining_info', '') });
                }}
            >
                <div className="grid gap-1.5">
                    <label htmlFor={`status-${program.id}`} className="text-[13px] font-bold">
                        Status program
                    </label>
                    <select id={`status-${program.id}`} className={selectClass} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                        {['draft', 'published', 'closed', 'archived'].map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </div>
                <div />
                <Field
                    id={`opens-${program.id}`}
                    label="Pendaftaran dibuka (WIB)"
                    type="datetime-local"
                    value={form.data.registration_opens_at}
                    onChange={(e) => form.setData('registration_opens_at', e.target.value)}
                    error={form.errors.registration_opens_at}
                />
                <Field
                    id={`closes-${program.id}`}
                    label="Pendaftaran ditutup (WIB)"
                    type="datetime-local"
                    value={form.data.registration_closes_at}
                    onChange={(e) => form.setData('registration_closes_at', e.target.value)}
                    error={form.errors.registration_closes_at}
                />
                <Field
                    id={`join-${program.id}`}
                    label="Link Zoom (https)"
                    type="url"
                    inputMode="url"
                    autoComplete="off"
                    placeholder={program.joining_info_set ? 'Tersimpan — isi untuk mengganti' : 'https://…'}
                    value={form.data.joining_info}
                    onChange={(e) => form.setData('joining_info', e.target.value)}
                    error={form.errors.joining_info}
                    hint="Disimpan terenkripsi; hanya peserta terkonfirmasi yang melihatnya setelah dirilis."
                />
                <label className="flex items-center gap-2 self-end text-sm font-bold">
                    <input
                        type="checkbox"
                        checked={form.data.release_joining_info}
                        onChange={(e) => form.setData('release_joining_info', e.target.checked)}
                        disabled={!program.joining_info_set && !form.data.joining_info}
                    />
                    Rilis link ke peserta terkonfirmasi
                    {program.joining_info_released_at ? <span className="font-normal text-muted">(sejak {formatWib(program.joining_info_released_at)})</span> : null}
                </label>
                <div className="md:col-span-2">
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan program'}
                    </button>
                </div>
            </form>
        </Card>
    );
}

function AgendaEditor({ program }: { program: Program }) {
    const [editing, setEditing] = useState<Agenda | 'new' | null>(null);

    return (
        <Card title={`Agenda — ${program.title}`}>
            <p className="text-xs text-muted">Waktu dalam WIB. Status "usulan" tetap ditandai sebagai jadwal usulan di portal. Portal diperbarui dalam beberapa menit.</p>
            {program.agenda.length === 0 ? <p className="text-sm text-muted">Belum ada agenda.</p> : null}
            <ol className="grid gap-2">
                {program.agenda.map((a) =>
                    editing !== 'new' && editing?.id === a.id ? (
                        <li key={a.id}>
                            <AgendaForm programId={program.id} item={a} onDone={() => setEditing(null)} />
                        </li>
                    ) : (
                        <li key={a.id} className="flex flex-wrap items-start justify-between gap-2 rounded-[12px] border border-line p-3">
                            <div>
                                <p className="font-bold">{a.title}</p>
                                <p className="text-xs text-muted">
                                    {formatWib(a.starts_at)}
                                    {a.duration_minutes ? ` · ${a.duration_minutes} menit` : ''} · {a.confirmation_status === 'confirmed' ? 'Terkonfirmasi' : 'Usulan'}
                                </p>
                                {a.description ? <p className="text-sm">{a.description}</p> : null}
                            </div>
                            <div className="flex gap-2">
                                <button type="button" className={secondaryButton} onClick={() => setEditing(a)}>
                                    Ubah
                                </button>
                                <button
                                    type="button"
                                    className={secondaryButton}
                                    onClick={() => {
                                        if (window.confirm(`Hapus agenda "${a.title}"?`)) router.delete(`/admin/agenda/${a.id}`, { preserveScroll: true });
                                    }}
                                >
                                    Hapus
                                </button>
                            </div>
                        </li>
                    ),
                )}
            </ol>
            {editing === 'new' ? (
                <AgendaForm programId={program.id} item={null} onDone={() => setEditing(null)} />
            ) : (
                <button type="button" className={`${secondaryButton} w-fit`} onClick={() => setEditing('new')}>
                    Tambah agenda
                </button>
            )}
        </Card>
    );
}

function AgendaForm({ programId, item, onDone }: { programId: string; item: Agenda | null; onDone: () => void }) {
    const form = useForm({
        title: item?.title ?? '',
        description: item?.description ?? '',
        starts_at: toWibInput(item?.starts_at ?? null),
        duration_minutes: item?.duration_minutes?.toString() ?? '',
        confirmation_status: item?.confirmation_status ?? 'tentative',
        sort_order: item?.sort_order?.toString() ?? '0',
    });
    const prefix = item ? `ag-${item.id}` : 'ag-new';

    return (
        <form
            className="grid grid-cols-1 gap-3 rounded-[12px] border border-orange p-3 md:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    ...d,
                    description: d.description || null,
                    starts_at: d.starts_at || null,
                    duration_minutes: d.duration_minutes ? Number(d.duration_minutes) : null,
                    sort_order: Number(d.sort_order || 0),
                }));
                const opts = { preserveScroll: true, onSuccess: onDone };
                if (item) form.put(`/admin/agenda/${item.id}`, opts);
                else form.post(`/admin/program/${programId}/agenda`, opts);
            }}
        >
            <Field id={`${prefix}-title`} label="Judul" required maxLength={160} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} error={form.errors.title} />
            <Field id={`${prefix}-starts`} label="Mulai (WIB)" type="datetime-local" value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} error={form.errors.starts_at} />
            <Field id={`${prefix}-duration`} label="Durasi (menit)" type="number" min={1} max={480} value={form.data.duration_minutes} onChange={(e) => form.setData('duration_minutes', e.target.value)} error={form.errors.duration_minutes} />
            <div className="grid gap-1.5">
                <label htmlFor={`${prefix}-status`} className="text-[13px] font-bold">
                    Status
                </label>
                <select id={`${prefix}-status`} className={selectClass} value={form.data.confirmation_status} onChange={(e) => form.setData('confirmation_status', e.target.value as Agenda['confirmation_status'])}>
                    <option value="tentative">Usulan</option>
                    <option value="confirmed">Terkonfirmasi</option>
                </select>
            </div>
            <Field id={`${prefix}-desc`} label="Deskripsi (opsional)" maxLength={240} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
            <Field id={`${prefix}-order`} label="Urutan" type="number" min={0} max={999} value={form.data.sort_order} onChange={(e) => form.setData('sort_order', e.target.value)} error={form.errors.sort_order} />
            <div className="flex gap-2 md:col-span-2">
                <button type="submit" className={primaryButton} disabled={form.processing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan agenda'}
                </button>
                <button type="button" className={secondaryButton} onClick={onDone}>
                    Batal
                </button>
            </div>
        </form>
    );
}

function LabForm({ lab }: { lab: Lab }) {
    const form = useForm({ capacity: String(lab.capacity), status: lab.status });
    const c = lab.counts;

    return (
        <Card title={lab.title}>
            <p className="text-xs text-muted">
                Terkonfirmasi {c.confirmed ?? 0} · Daftar tunggu {c.waitlisted ?? 0} · Menunggu verifikasi {c.pending_verification ?? 0}
            </p>
            <form
                className="grid gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, capacity: Number(d.capacity) }));
                    form.put(`/admin/lab/${lab.id}`, { preserveScroll: true });
                }}
            >
                <Field
                    id={`cap-${lab.id}`}
                    label="Kapasitas"
                    type="number"
                    min={0}
                    value={form.data.capacity}
                    onChange={(e) => form.setData('capacity', e.target.value)}
                    error={form.errors.capacity}
                    hint="Bila lab berstatus open, daftar tunggu dipromosikan otomatis (FIFO)."
                />
                <div className="grid gap-1.5">
                    <label htmlFor={`lstatus-${lab.id}`} className="text-[13px] font-bold">
                        Status lab
                    </label>
                    <select id={`lstatus-${lab.id}`} className={selectClass} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                        {['draft', 'open', 'full', 'closed'].map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </div>
                <button type="submit" className={primaryButton} disabled={form.processing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan lab'}
                </button>
            </form>
        </Card>
    );
}
