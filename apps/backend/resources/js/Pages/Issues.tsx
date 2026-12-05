import AdminLayout from '@/Components/AdminLayout';
import { Alert, Card, EmptyState, Field, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Issue = { id: string; issue_summary: string; proposed_action: string | null; owner_id: string | null; owner: string | null; due_at: string | null; status: string };
type Props = {
    programs: { id: string; title: string }[];
    filters: { program: string; status: string | null };
    owners: { id: string; name: string }[];
    rows: Issue[];
};

const STATUS: Record<string, string> = { open: 'Terbuka', in_progress: 'Ditangani', done: 'Selesai' };

/** Issue & Action Log (§14). Ringkasan tanpa identitas peserta — server menolak email/HP/nomor identitas. */
export default function Issues({ programs, filters, owners, rows }: Props) {
    const [editing, setEditing] = useState<Issue | 'new' | null>(null);

    function apply(next: Partial<Props['filters']>) {
        const merged = { ...filters, ...next };
        router.get('/admin/isu', Object.fromEntries(Object.entries(merged).filter(([, v]) => v)), { preserveState: false });
    }

    return (
        <AdminLayout title="Isu & Tindakan">
            <Alert tone="info">Tulis ringkasan layanan tanpa nama, email, nomor HP, atau nomor identitas peserta.</Alert>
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
                        Catat isu
                    </button>
                </div>
            </Card>

            {editing ? (
                <IssueForm
                    key={editing === 'new' ? 'new' : editing.id}
                    programId={filters.program}
                    owners={owners}
                    initial={editing === 'new' ? null : editing}
                    onDone={() => setEditing(null)}
                />
            ) : null}

            <Card title={`Isu (${rows.length})`}>
                {rows.length === 0 ? (
                    <EmptyState>Belum ada isu tercatat.</EmptyState>
                ) : (
                    <ul className="grid gap-2">
                        {rows.map((i) => (
                            <li key={i.id} className="grid gap-1 rounded-[12px] border border-line p-3">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <p className="font-bold">{i.issue_summary}</p>
                                    <button type="button" className={secondaryButton} onClick={() => setEditing(i)}>
                                        Ubah
                                    </button>
                                </div>
                                {i.proposed_action ? <p className="text-sm">Tindakan: {i.proposed_action}</p> : null}
                                <p className="text-xs text-muted">
                                    {STATUS[i.status] ?? i.status} · PIC {i.owner ?? '—'} · tenggat {formatWib(i.due_at)}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}

function IssueForm({ programId, owners, initial, onDone }: { programId: string; owners: Props['owners']; initial: Issue | null; onDone: () => void }) {
    const form = useForm({
        program_id: programId,
        issue_summary: initial?.issue_summary ?? '',
        proposed_action: initial?.proposed_action ?? '',
        owner_id: initial?.owner_id ?? '',
        due_date: initial?.due_at ? new Date(new Date(initial.due_at).getTime() + 7 * 3600 * 1000).toISOString().slice(0, 10) : '',
        status: initial?.status ?? 'open',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) => ({ ...d, proposed_action: d.proposed_action || null, owner_id: d.owner_id || null, due_date: d.due_date || null }));
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (initial) form.put(`/admin/isu/${initial.id}`, opts);
        else form.post('/admin/isu', opts);
    }

    return (
        <Card title={initial ? 'Ubah isu' : 'Isu baru'}>
            <form className="grid grid-cols-1 gap-3 md:grid-cols-2" onSubmit={submit}>
                <div className="grid gap-1.5 md:col-span-2">
                    <label htmlFor="issue_summary" className="text-[13px] font-bold">
                        Ringkasan isu
                    </label>
                    <textarea
                        id="issue_summary"
                        required
                        maxLength={500}
                        rows={2}
                        aria-invalid={form.errors.issue_summary ? true : undefined}
                        aria-describedby={form.errors.issue_summary ? 'issue_summary-error' : undefined}
                        className="rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2 aria-[invalid=true]:border-[#b42318]"
                        value={form.data.issue_summary}
                        onChange={(e) => form.setData('issue_summary', e.target.value)}
                    />
                    {form.errors.issue_summary ? (
                        <small id="issue_summary-error" className="text-xs font-semibold text-[#b42318]">
                            {form.errors.issue_summary}
                        </small>
                    ) : null}
                </div>
                <Field
                    id="proposed_action"
                    label="Tindakan yang disepakati"
                    maxLength={500}
                    value={form.data.proposed_action}
                    onChange={(e) => form.setData('proposed_action', e.target.value)}
                    error={form.errors.proposed_action}
                />
                <div className="grid gap-1.5">
                    <label htmlFor="owner_id" className="text-[13px] font-bold">
                        PIC
                    </label>
                    <select id="owner_id" className={selectClass} value={form.data.owner_id} onChange={(e) => form.setData('owner_id', e.target.value)}>
                        <option value="">Belum ditentukan</option>
                        {owners.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                    {form.errors.owner_id ? <small className="text-xs font-semibold text-[#b42318]">{form.errors.owner_id}</small> : null}
                </div>
                <Field id="due_date" label="Tenggat (WIB)" type="date" value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} error={form.errors.due_date} />
                {initial ? (
                    <div className="grid gap-1.5">
                        <label htmlFor="issue-status" className="text-[13px] font-bold">
                            Status
                        </label>
                        <select id="issue-status" className={selectClass} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            {Object.entries(STATUS).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                ) : null}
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
