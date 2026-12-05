<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Program;
use App\Modules\Reporting\KpiReport;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan KPI pilot & VOP (§15, AC12, AC13, ADR-015).
 * Hanya agregat; sel kecil disembunyikan; ekspor = agregat yang sama, diaudit & dibatasi.
 */
class ReportAdminController extends Controller
{
    public const LABELS = [
        'attended' => 'Hadir',
        'assessed' => 'Asesmen terisi',
        'completed' => 'Sesi selesai',
        'action_plan' => 'Action Plan',
        'first_step' => 'Langkah pertama D+7 (laporan peserta)',
        'first_step_verified' => 'Langkah pertama D+7 (terverifikasi)',
        'vop' => 'VOP D+30',
    ];

    public function index(Request $request, KpiReport $report): Response
    {
        [$programs, $selected, $cutoff] = $this->resolve($request);

        return Inertia::render('Reports', [
            'programs' => $programs->map(fn (Program $p) => ['id' => $p->id, 'title' => $p->title, 'is_demo' => (bool) $p->is_demo])->values(),
            'filters' => ['program' => $request->query('program', 'all'), 'cutoff' => $cutoff->setTimezone('Asia/Jakarta')->toDateString()],
            'report' => $this->rows($report->compute($selected, $cutoff)),
            'config' => [
                'min_cell' => (int) config('bukajalan.reporting.min_cell'),
                'vop_window_days' => (int) config('bukajalan.reporting.vop_window_days'),
                'first_step_days' => (int) config('bukajalan.reporting.first_step_days'),
            ],
            'has_demo' => $selected->contains(fn ($p) => (bool) $p->is_demo),
        ]);
    }

    public function export(Request $request, KpiReport $report, AuditLogger $audit): StreamedResponse
    {
        [, $selected, $cutoff] = $this->resolve($request);
        $data = $this->rows($report->compute($selected, $cutoff));

        $audit->record($request->user('staff')->id, 'report.exported', 'program', $selected->count() === 1 ? $selected->first()->id : null, [
            'view' => 'kpi', 'count' => $selected->count(),
        ]);

        $filename = 'kpi-buka-jalan-'.$cutoff->setTimezone('Asia/Jakarta')->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['indikator', 'nilai', 'denominator_hadir', 'persen', 'cut_off_utc', 'catatan']);
            foreach ($data['rows'] as $row) {
                fputcsv($out, [$row['label'], $row['value'] ?? '<'.$data['min_cell'], $data['denominator'] ?? '<'.$data['min_cell'],
                    $row['rate'] ?? '', $data['cutoff'], 'Agregat pilot; bukan representasi seluruh generasi.']);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }

    /** @return array{0: Collection<int, Program>, 1: Collection<int, Program>, 2: CarbonImmutable} */
    private function resolve(Request $request): array
    {
        $programs = StaffScope::reportPrograms($request->user('staff'))->orderBy('slug')->get();
        abort_if($programs->isEmpty(), 403, 'Tidak ada akses laporan.');

        $data = $request->validate([
            'program' => ['nullable', 'string', 'max:26'],
            'cutoff' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $programId = $data['program'] ?? 'all';
        $selected = $programId === 'all' ? $programs : $programs->where('id', $programId)->values();
        abort_if($selected->isEmpty(), 404);

        // Cut-off = akhir hari WIB yang dipilih, tidak melewati saat ini.
        $now = CarbonImmutable::now();
        $cutoff = isset($data['cutoff']) ? CarbonImmutable::parse($data['cutoff'], 'Asia/Jakarta')->endOfDay()->utc() : $now;

        return [$programs, $selected, $cutoff->greaterThan($now) ? $now : $cutoff];
    }

    /** Terapkan ambang publikasi. Persen hanya bila pembilang & denominator lolos ambang. */
    private function rows(array $computed): array
    {
        $denominator = KpiReport::suppress($computed['metrics']['attended']);
        $targets = config('bukajalan.reporting.targets');

        return [
            'cutoff' => $computed['cutoff'],
            'denominator' => $denominator,
            'programs_without_date' => $computed['programs_without_date'],
            'min_cell' => (int) config('bukajalan.reporting.min_cell'),
            'rows' => collect(self::LABELS)->map(function (string $label, string $key) use ($computed, $denominator, $targets) {
                $value = KpiReport::suppress($computed['metrics'][$key]);

                return [
                    'key' => $key,
                    'label' => $label,
                    'value' => $value,
                    'rate' => ($key !== 'attended' && $value !== null && $denominator) ? round($value / $denominator * 100, 1) : null,
                    'targets' => $targets[$key === 'first_step_verified' ? 'first_step' : $key] ?? null,
                ];
            })->values()->all(),
        ];
    }
}
