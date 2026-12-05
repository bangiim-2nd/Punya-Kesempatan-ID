import AdminLayout from '@/Components/AdminLayout';
import { Card, EmptyState, secondaryButton, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Row = { registration_id: string; name: string; attendance: 'not_recorded' | 'attended' | 'completed' | 'absent'; connect: boolean };
type Props = { labs: { id: string; title: string; program: string }[]; activeLab: string; sessionKey: string; roster: Row[] };

const LABEL: Record<Row['attendance'], string> = {
    not_recorded: 'Belum dicatat',
    attended: 'Hadir',
    completed: 'Selesai',
    absent: 'Tidak hadir',
};

/**
 * Kehadiran (§14). Connect hanya diberikan lewat konfirmasi fasilitator untuk peserta yang
 * hadir/selesai (§8.3). Login Zoom ≠ sesi selesai — status dicatat manual oleh fasilitator.
 */
export default function Attendance({ labs, activeLab, roster }: Props) {
    const [busy, setBusy] = useState<string | null>(null);

    function record(row: Row, status: 'attended' | 'completed' | 'absent', confirmConnect = false) {
        setBusy(row.registration_id);
        router.post(
            '/admin/kehadiran',
            { registration_id: row.registration_id, status, confirm_connect: confirmConnect },
            { preserveScroll: true, onFinish: () => setBusy(null) },
        );
    }

    return (
        <AdminLayout title="Kehadiran">
            <Card>
                <label htmlFor="lab" className="text-[13px] font-bold">
                    Lab
                </label>
                <select
                    id="lab"
                    className={selectClass}
                    value={activeLab}
                    onChange={(e) => router.get('/admin/kehadiran', { lab: e.target.value }, { preserveState: false })}
                >
                    {labs.map((l) => (
                        <option key={l.id} value={l.id}>
                            {l.program} — {l.title}
                        </option>
                    ))}
                </select>
                <p className="text-xs text-muted">Hanya peserta terkonfirmasi. Kontak peserta tidak ditampilkan.</p>
            </Card>

            <Card title={`Peserta (${roster.length})`}>
                {roster.length === 0 ? (
                    <EmptyState>Belum ada peserta terkonfirmasi di lab ini.</EmptyState>
                ) : (
                    <ul className="grid gap-2" aria-live="polite">
                        {roster.map((row) => {
                            const present = row.attendance === 'attended' || row.attendance === 'completed';
                            const disabled = busy === row.registration_id;
                            return (
                                <li key={row.registration_id} className="flex flex-wrap items-center justify-between gap-3 rounded-[12px] border border-line p-3">
                                    <div>
                                        <p className="font-bold">{row.name}</p>
                                        <p className="text-xs text-muted">
                                            {LABEL[row.attendance]}
                                            {row.connect ? ' · Stempel Connect aktif' : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <button type="button" className={secondaryButton} disabled={disabled} onClick={() => record(row, 'attended')}>
                                            Hadir
                                        </button>
                                        <button type="button" className={secondaryButton} disabled={disabled} onClick={() => record(row, 'completed')}>
                                            Selesai
                                        </button>
                                        <button type="button" className={secondaryButton} disabled={disabled} onClick={() => record(row, 'absent')}>
                                            Tidak hadir
                                        </button>
                                        {present && !row.connect ? (
                                            <button
                                                type="button"
                                                className={secondaryButton}
                                                disabled={disabled}
                                                onClick={() => record(row, row.attendance as 'attended' | 'completed', true)}
                                            >
                                                Konfirmasi Connect
                                            </button>
                                        ) : null}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}
