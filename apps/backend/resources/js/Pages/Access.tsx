import AdminLayout from '@/Components/AdminLayout';
import { Card, Field, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Assignment = { id: string; user_id: string; name: string; email: string; role: string; scope_type: string; scope: string; mfa: boolean };
type AuditRow = { id: string; action: string; resource_type: string; resource_id: string | null; actor: string; at: string; metadata: Record<string, unknown> | null };
type Props = {
    assignments: Assignment[];
    programs: { id: string; title: string; labs: { id: string; title: string }[] }[];
    roles: string[];
    auditFilter: string | null;
    audit: AuditRow[];
    breakGlassReasons: Record<string, string>;
    deletionRejectReasons: Record<string, string>;
    deletions: { id: string; active_registrations: number; requested_at: string }[];
};

const SCOPES: Record<string, string[]> = {
    facilitator: ['lab'],
    follow_up_officer: ['program', 'lab'],
    program_manager: ['program'],
    content_editor: ['global', 'program'],
    super_admin: ['global'],
    research_viewer: ['global', 'program'],
};

/** Access & Privacy (§14) — super admin. Semua perubahan diaudit; reset MFA butuh kode MFA Anda. */
export default function Access({ assignments, programs, roles, auditFilter, audit, breakGlassReasons, deletionRejectReasons, deletions }: Props) {
    return (
        <AdminLayout title="Akses & Privasi">
            <AssignForm programs={programs} roles={roles} breakGlassReasons={breakGlassReasons} />
            <Card title={`Role staf (${assignments.length})`}>
                <div className="min-w-0 overflow-x-auto rounded-[9px] focus-visible:outline-2 focus-visible:outline-orange" tabIndex={0} role="region" aria-label="Tabel role staf">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs text-muted">
                                <th scope="col" className="py-2 pr-3">Staf</th>
                                <th scope="col" className="py-2 pr-3">Role</th>
                                <th scope="col" className="py-2 pr-3">Scope</th>
                                <th scope="col" className="py-2 pr-3">MFA</th>
                                <th scope="col" className="py-2">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {assignments.map((a) => (
                                <AssignmentRow key={a.id} a={a} />
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
            <Card title="Jejak audit (150 terbaru)">
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const v = new FormData(e.currentTarget).get('action');
                        router.get('/admin/akses', v ? { action: String(v) } : {}, { preserveState: false });
                    }}
                >
                    <Field id="action" label="Filter aksi (awalan, mis. role. atau pii.)" defaultValue={auditFilter ?? ''} pattern="[a-z_.]*" />
                    <button type="submit" className={secondaryButton}>
                        Terapkan
                    </button>
                </form>
                <ul className="grid gap-1 text-xs">
                    {audit.map((r) => (
                        <li key={r.id} className="grid gap-0.5 border-b border-line py-1.5 last:border-0 md:grid-cols-[170px_160px_1fr]">
                            <span className="text-muted">{formatWib(r.at)}</span>
                            <span className="font-bold">{r.action}</span>
                            <span>
                                {r.actor} · {r.resource_type}
                                {r.metadata ? ` · ${Object.entries(r.metadata).map(([k, v]) => `${k}=${String(v)}`).join(', ')}` : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            </Card>
            <Card title={`Permintaan penghapusan data (${deletions.length})`}>
                <p className="text-sm text-muted">
                    Identitas pemohon tidak ditampilkan (permintaan diajukan dari sesi peserta). Pemrosesan memisahkan data dari identitas: nama,
                    email, sandi, sesi, consent, dan teks bebas dihapus; registrasi aktif dibatalkan. Angka agregat (kehadiran, stempel, verifikasi)
                    tetap tanpa identitas. Tidak dapat dibatalkan; salinan di backup terhapus setelah masa retensi backup.
                </p>
                {deletions.length === 0 ? (
                    <p className="text-sm text-muted">Tidak ada permintaan yang menunggu.</p>
                ) : (
                    <ul className="grid gap-2">
                        {deletions.map((d) => (
                            <DeletionRow key={d.id} item={d} reasons={deletionRejectReasons} />
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}

function DeletionRow({ item, reasons }: { item: Props['deletions'][number]; reasons: Record<string, string> }) {
    const [mode, setMode] = useState<'idle' | 'process' | 'reject'>('idle');
    const processForm = useForm({ code: '' });
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');

    return (
        <li className="grid gap-2 rounded-[12px] border border-line p-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span>
                    <b>Permintaan …{item.id.slice(-6)}</b>{' '}
                    <span className="text-xs text-muted">· {item.active_registrations} pendaftaran aktif akan dibatalkan</span>
                </span>
                <span className="text-xs text-muted">diminta {formatWib(item.requested_at)}</span>
            </div>
            {mode === 'idle' ? (
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={secondaryButton} onClick={() => setMode('process')}>
                        Anonimkan…
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => setMode('reject')}>
                        Tolak…
                    </button>
                </div>
            ) : null}
            {mode === 'process' ? (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        processForm.post(`/admin/akses/penghapusan/${item.id}/proses`, { preserveScroll: true, onSuccess: () => setMode('idle') });
                    }}
                >
                    <Field
                        id={`del-code-${item.id}`}
                        label="Kode MFA Anda"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        required
                        value={processForm.data.code}
                        onChange={(e) => processForm.setData('code', e.target.value)}
                        error={processForm.errors.code}
                    />
                    <button type="submit" className={primaryButton} disabled={processForm.processing}>
                        Konfirmasi anonimisasi
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => setMode('idle')}>
                        Batal
                    </button>
                </form>
            ) : null}
            {mode === 'reject' ? (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(`/admin/akses/penghapusan/${item.id}/tolak`, { reason_code: reason }, { preserveScroll: true, onSuccess: () => setMode('idle') });
                    }}
                >
                    <div className="grid gap-1.5">
                        <label htmlFor={`del-reason-${item.id}`} className="text-[13px] font-bold">
                            Alasan
                        </label>
                        <select id={`del-reason-${item.id}`} className={selectClass} value={reason} onChange={(e) => setReason(e.target.value)}>
                            {Object.entries(reasons).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <button type="submit" className={primaryButton}>
                        Tolak permintaan
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => setMode('idle')}>
                        Batal
                    </button>
                </form>
            ) : null}
        </li>
    );
}

function AssignmentRow({ a }: { a: Assignment }) {
    const [mode, setMode] = useState<'idle' | 'revoke' | 'reset'>('idle');
    const form = useForm({ code: '' });

    return (
        <tr className="border-b border-line align-top last:border-0">
            <td className="py-2 pr-3">
                <b>{a.name}</b>
                <br />
                <span className="text-xs text-muted">{a.email}</span>
            </td>
            <td className="py-2 pr-3">{a.role}</td>
            <td className="py-2 pr-3">{a.scope}</td>
            <td className="py-2 pr-3">{a.mfa ? 'Aktif' : 'Belum'}</td>
            <td className="grid gap-2 py-2">
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={secondaryButton} onClick={() => setMode(mode === 'revoke' ? 'idle' : 'revoke')}>
                        Cabut
                    </button>
                    {a.mfa ? (
                        <button type="button" className={secondaryButton} onClick={() => setMode(mode === 'reset' ? 'idle' : 'reset')}>
                            Reset MFA
                        </button>
                    ) : null}
                </div>
                {mode !== 'idle' ? (
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const opts = { preserveScroll: true, onSuccess: () => setMode('idle') };
                            if (mode === 'revoke') form.delete(`/admin/akses/role/${a.id}`, opts);
                            else form.post(`/admin/akses/mfa-reset/${a.user_id}`, opts);
                        }}
                    >
                        <p className="w-full text-xs text-muted">
                            {mode === 'revoke' ? `Cabut role ${a.role} dari ${a.name}.` : `Reset MFA ${a.name}: sandi dikosongkan dan undangan baru dikirim.`}
                        </p>
                        <Field
                            id={`code-${a.id}`}
                            label="Kode MFA Anda"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value)}
                            error={form.errors.code}
                        />
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {mode === 'revoke' ? 'Konfirmasi cabut' : 'Konfirmasi reset'}
                        </button>
                    </form>
                ) : null}
            </td>
        </tr>
    );
}

function AssignForm({ programs, roles, breakGlassReasons }: { programs: Props['programs']; roles: string[]; breakGlassReasons: Record<string, string> }) {
    const form = useForm({ email: '', name: '', role: roles[0], scope_type: SCOPES[roles[0]][0], scope_id: '', code: '', break_glass_reason: '' });
    const scopes = SCOPES[form.data.role] ?? ['global'];
    const options =
        form.data.scope_type === 'program'
            ? programs.map((p) => ({ id: p.id, label: p.title }))
            : programs.flatMap((p) => p.labs.map((l) => ({ id: l.id, label: `${p.title} — ${l.title}` })));

    return (
        <Card title="Beri role">
            <form
                className="grid grid-cols-1 gap-3 md:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, scope_id: d.scope_type === 'global' ? null : d.scope_id || null, break_glass_reason: d.break_glass_reason || null }));
                    form.post('/admin/akses/role', { preserveScroll: true, onSuccess: () => form.reset() });
                }}
            >
                <Field id="email" label="Email staf" type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Field id="name" label="Nama" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                <div className="grid gap-1.5">
                    <label htmlFor="role" className="text-[13px] font-bold">
                        Role
                    </label>
                    <select
                        id="role"
                        className={selectClass}
                        value={form.data.role}
                        onChange={(e) => form.setData({ ...form.data, role: e.target.value, scope_type: SCOPES[e.target.value][0], scope_id: '' })}
                    >
                        {roles.map((r) => (
                            <option key={r} value={r}>
                                {r}
                            </option>
                        ))}
                    </select>
                    {form.errors.role ? <small className="text-xs font-semibold text-[#b42318]">{form.errors.role}</small> : null}
                </div>
                <div className="grid gap-1.5">
                    <label htmlFor="scope_type" className="text-[13px] font-bold">
                        Scope
                    </label>
                    <select id="scope_type" className={selectClass} value={form.data.scope_type} onChange={(e) => form.setData({ ...form.data, scope_type: e.target.value, scope_id: '' })}>
                        {scopes.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </div>
                {form.data.scope_type !== 'global' ? (
                    <div className="grid gap-1.5 md:col-span-2">
                        <label htmlFor="scope_id" className="text-[13px] font-bold">
                            {form.data.scope_type === 'program' ? 'Program' : 'Lab'}
                        </label>
                        <select id="scope_id" required className={selectClass} value={form.data.scope_id} onChange={(e) => form.setData('scope_id', e.target.value)}>
                            <option value="">Pilih…</option>
                            {options.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                        {form.errors.scope_id ? <small className="text-xs font-semibold text-[#b42318]">{form.errors.scope_id}</small> : null}
                    </div>
                ) : null}
                <div className="grid gap-1.5">
                    <label htmlFor="break_glass_reason" className="text-[13px] font-bold">
                        Alasan break-glass (wajib bila memberi akses data peserta ke diri sendiri)
                    </label>
                    <select
                        id="break_glass_reason"
                        className={selectClass}
                        value={form.data.break_glass_reason}
                        onChange={(e) => form.setData('break_glass_reason', e.target.value)}
                    >
                        <option value="">Tidak berlaku</option>
                        {Object.entries(breakGlassReasons).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    {form.errors.break_glass_reason ? <small className="text-xs font-semibold text-[#b42318]">{form.errors.break_glass_reason}</small> : null}
                </div>
                <Field
                    id="assign-code"
                    label="Kode MFA Anda"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    required
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value)}
                    error={form.errors.code}
                />
                <div className="md:col-span-2">
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        Beri role
                    </button>
                    <p className="mt-1 text-xs text-muted">Akun baru menerima undangan atur sandi; MFA wajib saat masuk pertama.</p>
                </div>
            </form>
        </Card>
    );
}
