import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, formatWib, primaryButton, secondaryButton, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Item = { id: string; name: string; lab: string; goal: string; action: string; version: number; note: string | null; submitted_at: string };
type Verified = { id: string; name: string; lab: string; goal: string; version: number; submitted_at: string; verified_at: string };
type Props = { queue: Item[]; verified: Verified[]; reasons: Record<string, string>; revokeReasons: Record<string, string> };

/**
 * Review laporan "selesai" (§8.4, AC08). Self-report tidak pernah otomatis terverifikasi.
 * Catatan keputusan tampil ke peserta — jangan memuat data pribadi.
 */
export default function Review({ queue, verified, reasons, revokeReasons }: Props) {
    const [tab, setTab] = useState<'queue' | 'verified'>('queue');

    return (
        <AdminLayout title="Review tindak lanjut">
            <div role="tablist" aria-label="Daftar review" className="flex gap-2">
                <button type="button" role="tab" aria-selected={tab === 'queue'} className={tab === 'queue' ? primaryButton : secondaryButton} onClick={() => setTab('queue')}>
                    Menunggu review ({queue.length})
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected={tab === 'verified'}
                    className={tab === 'verified' ? primaryButton : secondaryButton}
                    onClick={() => setTab('verified')}
                >
                    Terverifikasi ({verified.length})
                </button>
            </div>
            {tab === 'queue' ? (
                <Card title="Menunggu review">
                    {queue.length === 0 ? (
                        <EmptyState>Tidak ada laporan yang menunggu review.</EmptyState>
                    ) : (
                        <ul className="grid gap-3">
                            {queue.map((item) => (
                                <ReviewItem key={item.id} item={item} reasons={reasons} />
                            ))}
                        </ul>
                    )}
                </Card>
            ) : (
                <Card title="Verifikasi berlaku">
                    <p className="text-sm text-muted">Mencabut verifikasi mengeluarkan laporan ini dari VOP. Alasan tampil ke peserta.</p>
                    {verified.length === 0 ? (
                        <EmptyState>Belum ada verifikasi.</EmptyState>
                    ) : (
                        <ul className="grid gap-3">
                            {verified.map((v) => (
                                <VerifiedItem key={v.id} item={v} reasons={revokeReasons} />
                            ))}
                        </ul>
                    )}
                </Card>
            )}
        </AdminLayout>
    );
}

function VerifiedItem({ item, reasons }: { item: Verified; reasons: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');
    const [busy, setBusy] = useState(false);

    return (
        <li className="grid gap-2 rounded-[12px] border border-line p-4">
            <p className="text-xs text-muted">
                {item.lab} · rencana v{item.version} · diverifikasi {formatWib(item.verified_at)}
            </p>
            <p className="font-bold">{item.name}</p>
            <p className="text-sm">{item.goal}</p>
            {open ? (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        setBusy(true);
                        router.post(
                            '/admin/review',
                            { progress_update_id: item.id, decision: 'revoked', reason_code: reason },
                            { preserveScroll: true, onFinish: () => setBusy(false) },
                        );
                    }}
                >
                    <div className="grid gap-1.5">
                        <label htmlFor={`revoke-${item.id}`} className="text-[13px] font-bold">
                            Alasan pencabutan
                        </label>
                        <select id={`revoke-${item.id}`} className={selectClass} value={reason} onChange={(e) => setReason(e.target.value)}>
                            {Object.entries(reasons).map(([code, label]) => (
                                <option key={code} value={code}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <button type="submit" className={primaryButton} disabled={busy}>
                        Cabut verifikasi
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => setOpen(false)}>
                        Batal
                    </button>
                </form>
            ) : (
                <div>
                    <button type="button" className={secondaryButton} onClick={() => setOpen(true)}>
                        Cabut…
                    </button>
                </div>
            )}
        </li>
    );
}

function ReviewItem({ item, reasons }: { item: Item; reasons: Record<string, string> }) {
    const [mode, setMode] = useState<'idle' | 'needs_revision'>('idle');
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);

    function decide(decision: 'verified' | 'needs_revision' | 'revoked') {
        setBusy(true);
        router.post(
            '/admin/review',
            { progress_update_id: item.id, decision, reason_code: decision === 'verified' ? null : reason, note: note || null },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <li className="grid gap-2 rounded-[12px] border border-line p-4">
            <p className="text-xs text-muted">
                {item.lab} · rencana v{item.version} · dilaporkan {formatWib(item.submitted_at)}
            </p>
            <p className="font-bold">{item.name}</p>
            <dl className="grid gap-1 text-sm">
                <div>
                    <dt className="inline font-bold">Tujuan: </dt>
                    <dd className="inline">{item.goal}</dd>
                </div>
                <div>
                    <dt className="inline font-bold">Langkah: </dt>
                    <dd className="inline">{item.action}</dd>
                </div>
                {item.note ? (
                    <div>
                        <dt className="inline font-bold">Catatan peserta: </dt>
                        <dd className="inline">{item.note}</dd>
                    </div>
                ) : null}
            </dl>
            {mode === 'idle' ? (
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={primaryButton} disabled={busy} onClick={() => decide('verified')}>
                        Verifikasi
                    </button>
                    <button type="button" className={secondaryButton} disabled={busy} onClick={() => setMode('needs_revision')}>
                        Perlu revisi
                    </button>
                </div>
            ) : (
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        decide(mode);
                    }}
                >
                    <label htmlFor={`reason-${item.id}`} className="text-[13px] font-bold">
                        Alasan
                    </label>
                    <select id={`reason-${item.id}`} className={selectClass} value={reason} onChange={(e) => setReason(e.target.value)}>
                        {Object.entries(reasons).map(([code, label]) => (
                            <option key={code} value={code}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <label htmlFor={`note-${item.id}`} className="text-[13px] font-bold">
                        Catatan singkat (opsional, tampil ke peserta)
                    </label>
                    <input
                        id={`note-${item.id}`}
                        maxLength={240}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        className="min-h-[44px] rounded-[9px] border border-[#d9d9d6] bg-paper px-3 py-2"
                    />
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" className={primaryButton} disabled={busy}>
                            Kirim keputusan
                        </button>
                        <button type="button" className={secondaryButton} disabled={busy} onClick={() => setMode('idle')}>
                            Batal
                        </button>
                    </div>
                </form>
            )}
        </li>
    );
}
