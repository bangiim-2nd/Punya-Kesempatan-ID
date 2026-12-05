import AdminLayout from '@/Components/AdminLayout';
import { Card, Field, formatWib, primaryButton, selectClass, toWibInput } from '@/Components/ui';
import { useForm } from '@inertiajs/react';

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
