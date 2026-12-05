import AdminLayout from '@/Components/AdminLayout';
import { Alert, Card, formatWib, secondaryButton, selectClass } from '@/Components/ui';
import { router } from '@inertiajs/react';

type Row = { key: string; label: string; value: number | null; rate: number | null; targets: [number, number, number] | null };
type Props = {
    programs: { id: string; title: string; is_demo: boolean }[];
    filters: { program: string; cutoff: string };
    report: { cutoff: string; denominator: number | null; programs_without_date: number; min_cell: number; rows: Row[] };
    config: { min_cell: number; vop_window_days: number; first_step_days: number };
    has_demo: boolean;
    monthly_cutoff: boolean;
    snapshot: {
        version: string;
        cutoff: string;
        respondents: number | null;
        questions: { key: string; label: string; options: { code: string; label: string; value: number | null }[] }[];
    };
};

/**
 * Laporan KPI pilot & VOP (§15). Hanya agregat. Sel di bawah ambang publikasi ditampilkan
 * sebagai "<n" — tidak ada drill-down per orang atau kelompok kecil.
 */
export default function Reports({ programs, filters, report, config, has_demo, monthly_cutoff, snapshot }: Props) {
    const hidden = `<${report.min_cell}`;

    function apply(next: Partial<Props['filters']>) {
        router.get('/admin/laporan', { ...filters, ...next }, { preserveState: false });
    }

    const exportUrl = `/admin/laporan/ekspor?${new URLSearchParams(filters).toString()}`;

    return (
        <AdminLayout title="Laporan KPI & VOP">
            <Card>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-[1fr_auto_auto] md:items-end">
                    <div className="grid gap-1.5">
                        <label htmlFor="program" className="text-[13px] font-bold">
                            Program
                        </label>
                        <select id="program" className={selectClass} value={filters.program} onChange={(e) => apply({ program: e.target.value })}>
                            <option value="all">Semua program (user dideduplikasi)</option>
                            {programs.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.title}
                                    {p.is_demo ? ' (demo)' : ''}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <label htmlFor="cutoff" className="text-[13px] font-bold">
                            Cut-off (akhir hari, WIB)
                        </label>
                        <input
                            id="cutoff"
                            type="date"
                            className={selectClass}
                            value={filters.cutoff}
                            onChange={(e) => e.target.value && apply({ cutoff: e.target.value })}
                        />
                    </div>
                    <a href={exportUrl} className={secondaryButton}>
                        Ekspor CSV (agregat)
                    </a>
                </div>
            </Card>

            {monthly_cutoff ? (
                <Alert tone="info">Untuk akses agregat, cut-off dibulatkan ke akhir bulan yang sudah lewat agar perubahan harian tidak dapat mengidentifikasi individu.</Alert>
            ) : null}
            {has_demo ? <Alert tone="info">Data mencakup program berlabel demo — jangan dilaporkan sebagai hasil pilot resmi.</Alert> : null}
            {report.programs_without_date > 0 ? (
                <Alert tone="info">{report.programs_without_date} program belum punya tanggal kegiatan, sehingga indikator D+7 dan D+30 untuk program itu belum dihitung.</Alert>
            ) : null}

            <Card title="Indikator">
                <p className="text-sm text-muted">
                    Cut-off <b>{formatWib(report.cutoff)}</b> · Denominator (peserta hadir unik): <b>{report.denominator ?? hidden}</b>
                </p>
                <div className="min-w-0 overflow-x-auto rounded-[9px] focus-visible:outline-2 focus-visible:outline-orange" tabIndex={0} role="region" aria-label="Tabel indikator">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Indikator KPI pilot dan VOP</caption>
                        <thead>
                            <tr className="border-b border-line text-xs text-muted">
                                <th scope="col" className="py-2 pr-3">Indikator</th>
                                <th scope="col" className="py-2 pr-3 text-right">Nilai</th>
                                <th scope="col" className="py-2 pr-3 text-right">% dari hadir</th>
                                <th scope="col" className="py-2 text-right">Target ilustratif 50 / 75 / 100</th>
                            </tr>
                        </thead>
                        <tbody>
                            {report.rows.map((r) => (
                                <tr key={r.key} className={`border-b border-line last:border-0 ${r.key === 'vop' ? 'font-extrabold' : ''}`}>
                                    <th scope="row" className="py-2 pr-3 font-bold">
                                        {r.label}
                                    </th>
                                    <td className="py-2 pr-3 text-right tabular-nums">{r.value ?? hidden}</td>
                                    <td className="py-2 pr-3 text-right tabular-nums">{r.rate === null ? '—' : `${r.rate}%`}</td>
                                    <td className="py-2 text-right tabular-nums text-muted">{r.targets ? r.targets.join(' / ') : '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card title="Opportunity Snapshot (Check-In sukarela)">
                <p className="text-sm text-muted">
                    Cut-off snapshot <b>{formatWib(snapshot.cutoff)}</b> (akhir bulan yang sudah lewat) · Responden: <b>{snapshot.respondents ?? hidden}</b> · versi{' '}
                    {snapshot.version}. Hanya jumlah per pilihan; jawaban teks peserta tidak
                    ditampilkan. Untuk evaluasi kebutuhan layanan, bukan gambaran seluruh generasi.
                </p>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    {snapshot.questions.map((q) => (
                        <div key={q.key} className="min-w-0">
                            <h3 className="mb-2 text-sm font-extrabold">{q.label}</h3>
                            <ul className="grid gap-1 text-sm">
                                {q.options.map((o) => (
                                    <li key={o.code} className="flex justify-between gap-3 border-b border-line py-1 last:border-0">
                                        <span>{o.label}</span>
                                        <span className="tabular-nums">{o.value ?? hidden}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            </Card>

            <Card title="Definisi">
                <ul className="grid list-disc gap-1.5 pl-5 text-sm text-[#4b535a]">
                    <li>Denominator: peserta unik dengan kehadiran tercatat “hadir” atau “selesai” sampai cut-off.</li>
                    <li>
                        Langkah pertama D+{config.first_step_days}: peserta hadir yang melaporkan langkah selesai antara hari kegiatan dan D+{config.first_step_days}.
                        Jumlah yang terverifikasi ditampilkan terpisah.
                    </li>
                    <li>
                        VOP D+{config.vop_window_days}: <code>COUNT(DISTINCT user)</code> peserta hadir dengan laporan selesai yang dikirim sampai D+{config.vop_window_days},
                        diverifikasi petugas, dan tidak dicabut sampai cut-off. Registrasi, stempel, dan rencana saja tidak dihitung.
                    </li>
                    <li>Nilai 1–{config.min_cell - 1} disembunyikan agar kelompok kecil tidak dapat dikenali.</li>
                    <li>Target berasal dari dokumen perencanaan (ilustratif), bukan hasil aktual. Data pilot tidak mewakili seluruh generasi.</li>
                </ul>
            </Card>
        </AdminLayout>
    );
}
