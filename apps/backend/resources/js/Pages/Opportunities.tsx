import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, Field, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Opp = {
    id: string;
    category: string;
    title: string;
    description: string | null;
    output: string | null;
    eligibility: string | null;
    cost_info: string | null;
    quota: number | null;
    location: string | null;
    deadline: string | null;
    source_url: string;
    pic: string | null;
    status: string;
    last_verified_at: string | null;
    expired: boolean;
};
type Props = {
    programs: { id: string; title: string }[];
    filters: { program: string; status: string | null };
    canPublish: boolean;
    categories: string[];
    rows: Opp[];
};

const STATUS: Record<string, string> = { draft: 'Draf', in_review: 'Menunggu review', published: 'Tayang', expired: 'Kedaluwarsa', archived: 'Arsip' };
const CATEGORY: Record<string, string> = { career: 'Karier', skill: 'Skill', business: 'Usaha' };

/** Opportunity Inventory (§14). Publish hanya oleh program manager setelah sumber, syarat, dan biaya lengkap. */
export default function Opportunities({ programs, filters, canPublish, categories, rows }: Props) {
    const [editing, setEditing] = useState<Opp | 'new' | null>(null);

    function apply(next: Partial<Props['filters']>) {
        const merged = { ...filters, ...next };
        router.get('/admin/peluang', Object.fromEntries(Object.entries(merged).filter(([, v]) => v)), { preserveState: false });
    }

    function transition(o: Opp, to: string) {
        router.post(`/admin/peluang/${o.id}/status`, { to }, { preserveScroll: true });
    }

    return (
        <AdminLayout title="Opportunity Inventory">
            <Card>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-[1fr_1fr_auto] md:items-end">
                    <div className="grid gap-1.5">
                        <label htmlFor="program" className="text-[13px] font-bold">
                            Program
                        </label>
                        <select id="program" className={selectClass} value={filters.program} onChange={(e) => apply({ program: e.target.value })}>
                            {programs.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.title}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <label htmlFor="status" className="text-[13px] font-bold">
                            Status
                        </label>
                        <select id="status" className={selectClass} value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || null })}>
                            <option value="">Semua status</option>
                            {Object.entries(STATUS).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <button type="button" className={primaryButton} onClick={() => setEditing('new')}>
                        Tambah peluang
                    </button>
                </div>
            </Card>

            {editing ? (
                <OppForm
                    key={editing === 'new' ? 'new' : editing.id}
                    programId={filters.program}
                    categories={categories}
                    initial={editing === 'new' ? null : editing}
                    onDone={() => setEditing(null)}
                />
            ) : null}

            <Card title={`Peluang (${rows.length})`}>
                {rows.length === 0 ? (
                    <EmptyState>Belum ada peluang untuk filter ini.</EmptyState>
                ) : (
                    <ul className="grid gap-2">
                        {rows.map((o) => (
                            <li key={o.id} className="grid gap-2 rounded-[12px] border border-line p-3">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p className="font-bold">{o.title}</p>
                                        <p className="text-xs text-muted">
                                            {CATEGORY[o.category] ?? o.category} · {STATUS[o.status] ?? o.status}
                                            {o.expired ? ' · tenggat lewat' : ''}
                                            {o.deadline ? ` · tenggat ${o.deadline}` : ''}
                                            {o.last_verified_at ? ` · diverifikasi ${formatWib(o.last_verified_at)}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <button type="button" className={secondaryButton} onClick={() => setEditing(o)}>
                                            Ubah
                                        </button>
                                        {o.status === 'draft' ? (
                                            <button type="button" className={secondaryButton} onClick={() => transition(o, 'in_review')}>
                                                Ajukan review
                                            </button>
                                        ) : null}
                                        {o.status === 'in_review' && canPublish ? (
                                            <button type="button" className={secondaryButton} onClick={() => transition(o, 'published')}>
                                                Terbitkan
                                            </button>
                                        ) : null}
                                        {o.status === 'in_review' ? (
                                            <button type="button" className={secondaryButton} onClick={() => transition(o, 'draft')}>
                                                Kembalikan ke draf
                                            </button>
                                        ) : null}
                                        {o.status !== 'archived' ? (
                                            <button type="button" className={secondaryButton} onClick={() => transition(o, 'archived')}>
                                                Arsipkan
                                            </button>
                                        ) : (
                                            <button type="button" className={secondaryButton} onClick={() => transition(o, 'draft')}>
                                                Pulihkan ke draf
                                            </button>
                                        )}
                                    </div>
                                </div>
                                <p className="truncate text-xs text-muted">Sumber: {o.source_url}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}

function OppForm({ programId, categories, initial, onDone }: { programId: string; categories: string[]; initial: Opp | null; onDone: () => void }) {
    const form = useForm({
        program_id: programId,
        category: initial?.category ?? categories[0],
        title: initial?.title ?? '',
        description: initial?.description ?? '',
        output: initial?.output ?? '',
        eligibility: initial?.eligibility ?? '',
        cost_info: initial?.cost_info ?? '',
        quota: initial?.quota?.toString() ?? '',
        location: initial?.location ?? '',
        deadline: initial?.deadline ?? '',
        source_url: initial?.source_url ?? '',
        pic: initial?.pic ?? '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) =>
            Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : k === 'quota' ? Number(v) : v])) as typeof d,
        );
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (initial) form.put(`/admin/peluang/${initial.id}`, opts);
        else form.post('/admin/peluang', opts);
    }

    const text = (id: keyof typeof form.data, label: string, extra: Record<string, unknown> = {}) => (
        <Field
            id={`opp-${id}`}
            label={label}
            value={form.data[id]}
            onChange={(e) => form.setData(id, e.target.value)}
            error={form.errors[id]}
            {...extra}
        />
    );

    return (
        <Card title={initial ? `Ubah: ${initial.title}` : 'Peluang baru'}>
            {initial?.status === 'published' ? <p className="text-sm text-muted">Mengubah peluang yang tayang akan mengembalikannya ke review.</p> : null}
            <form className="grid grid-cols-1 gap-3 md:grid-cols-2" onSubmit={submit}>
                <div className="grid gap-1.5">
                    <label htmlFor="opp-category" className="text-[13px] font-bold">
                        Kategori
                    </label>
                    <select id="opp-category" className={selectClass} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                        {categories.map((c) => (
                            <option key={c} value={c}>
                                {CATEGORY[c] ?? c}
                            </option>
                        ))}
                    </select>
                </div>
                {text('title', 'Judul', { required: true, maxLength: 160 })}
                {text('source_url', 'Sumber resmi (https)', { required: true, type: 'url', maxLength: 255 })}
                {text('deadline', 'Tenggat', { type: 'date' })}
                {text('eligibility', 'Syarat (wajib sebelum terbit)', { maxLength: 2000 })}
                {text('cost_info', 'Info biaya (wajib sebelum terbit)', { maxLength: 240, placeholder: 'mis. Gratis' })}
                {text('output', 'Hasil yang didapat', { maxLength: 240 })}
                {text('location', 'Lokasi', { maxLength: 160 })}
                {text('quota', 'Kuota', { type: 'number', min: 0 })}
                {text('pic', 'PIC mitra (internal, tidak tampil ke peserta)', { maxLength: 120 })}
                <div className="grid gap-1.5 md:col-span-2">
                    <label htmlFor="opp-description" className="text-[13px] font-bold">
                        Deskripsi
                    </label>
                    <textarea
                        id="opp-description"
                        maxLength={2000}
                        rows={3}
                        className="rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2"
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </div>
                <div className="flex gap-2 md:col-span-2">
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan'}
                    </button>
                    <button type="button" className={secondaryButton} onClick={onDone}>
                        Batal
                    </button>
                </div>
            </form>
        </Card>
    );
}
