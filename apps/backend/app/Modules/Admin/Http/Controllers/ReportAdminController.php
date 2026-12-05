<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Program;
use App\Modules\Participation\Support\CheckInSchema;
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
        [$programs, $selected, $cutoff, $monthly] = $this->resolve($request);

        return Inertia::render('Reports', [
            'programs' => $programs->map(fn (Program $p) => ['id' => $p->id, 'title' => $p->title, 'is_demo' => (bool) $p->is_demo])->values(),
            'filters' => ['program' => $request->query('program', 'all'), 'cutoff' => $cutoff->setTimezone('Asia/Jakarta')->toDateString()],
            'report' => $this->rows($report, $selected, $cutoff),
            'monthly_cutoff' => $monthly,
            'snapshot' => $this->snapshot($report, $selected, $cutoff),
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
        $data = $this->rows($report, $selected, $cutoff);

        // Konteks cukup untuk merekonstruksi ekspor (review privacy N2): cut-off + jumlah program.
        $audit->record($request->user('staff')->id, 'report.exported', 'program', $selected->count() === 1 ? $selected->first()->id : null, [
            'view' => 'kpi', 'count' => $selected->count(), 'cutoff' => $cutoff->setTimezone('Asia/Jakarta')->toDateString(),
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

    /** @return array{0: Collection<int, Program>, 1: Collection<int, Program>, 2: CarbonImmutable, 3: bool} */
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
        $cutoff = $cutoff->greaterThan($now) ? $now : $cutoff;

        // Peran agregat-saja (research_viewer/super_admin, atau PM yang tidak memegang semua program
        // terpilih): cut-off dibulatkan ke akhir bulan yang sudah lewat, agar selisih harian tidak
        // dapat dipakai mengidentifikasi individu (review privacy E07 M2).
        $operational = StaffScope::programs($request->user('staff'), 'program_manager')->whereIn('id', $selected->pluck('id'))->count() === $selected->count();
        if (! $operational) {
            $wib = $cutoff->setTimezone('Asia/Jakarta');
            $monthEnd = $wib->endOfMonth();
            $cutoff = ($monthEnd->greaterThan($now) ? $wib->startOfMonth()->subSecond() : $monthEnd)->utc();
        }

        return [$programs, $selected, $cutoff, ! $operational];
    }

    /** Akhir bulan (WIB) yang sudah lewat dari suatu titik waktu. */
    private static function monthEnd(CarbonImmutable $at): CarbonImmutable
    {
        $wib = $at->setTimezone('Asia/Jakarta');
        $end = $wib->endOfMonth();

        return ($end->greaterThan(CarbonImmutable::now()) ? $wib->startOfMonth()->subSecond() : $end)->utc();
    }

    /**
     * Opportunity Snapshot ter-supresi: responden < min → seluruh snapshot disembunyikan;
     * sel 1..min-1 disembunyikan; untuk pilihan tunggal, bila hanya satu sel kecil maka sel
     * terkecil berikutnya ikut disembunyikan (total − sisa tidak dapat membukanya); agregat
     * beberapa program disembunyikan bila ADA program dengan responden kecil.
     */
    private function snapshot(KpiReport $report, Collection $selected, CarbonImmutable $cutoff): array
    {
        // Jawaban per kategori = atribut pribadi → cut-off snapshot SELALU akhir bulan yang sudah
        // lewat untuk semua peran (termasuk PM yang mengenal peserta), dan snapshot disembunyikan
        // bila responden baru sejak snapshot bulan sebelumnya 1..min-1 (anti-differencing, E08 M1).
        $snapCutoff = self::monthEnd($cutoff);
        $previous = self::monthEnd($snapCutoff->setTimezone('Asia/Jakarta')->startOfMonth()->subSecond()->utc());
        $raw = $report->snapshot($selected, $snapCutoff);
        $before = $report->snapshot($selected, $previous)['respondents'];
        $min = (int) config('bukajalan.reporting.min_cell');
        $small = fn (int $n): bool => $n > 0 && $n < $min;
        $delta = $raw['respondents'] - $before;
        $hiddenAll = $raw['respondents'] < $min
            || ($delta > 0 && $delta < $min)
            || ($selected->count() > 1 && collect($raw['per_program'])->contains($small));

        $questions = [];
        foreach (CheckInSchema::aggregatable() as $key => $q) {
            $counts = $raw['questions'][$key];
            $hidden = array_keys(array_filter($counts, $small));
            if ($q['type'] === 'single' && count($hidden) === 1) {
                $candidates = array_filter($counts, fn ($n, $k) => $n >= $min && ! in_array($k, $hidden, true), ARRAY_FILTER_USE_BOTH);
                asort($candidates);
                if ($candidates !== []) {
                    $hidden[] = array_key_first($candidates);
                }
            }
            $questions[] = [
                'key' => $key,
                'label' => $q['label'],
                'options' => collect($q['options'])->map(fn ($label, $code) => [
                    'code' => $code,
                    'label' => $label,
                    'value' => $hiddenAll || in_array($code, $hidden, true) ? null : $counts[$code],
                ])->values()->all(),
            ];
        }

        return [
            'version' => CheckInSchema::VERSION,
            'cutoff' => $snapCutoff->toIso8601ZuluString(),
            'respondents' => $hiddenAll ? null : $raw['respondents'],
            'questions' => $questions,
        ];
    }

    /**
     * Ambang publikasi (§15, review privacy E07 M2):
     * - primer: nilai 1..min-1 disembunyikan;
     * - komplementer: bila (hadir − nilai) atau (langkah pertama − terverifikasi) berada di 1..min-1;
     * - lintas program: pada agregat beberapa program, metrik disembunyikan bila ada program
     *   memiliki sel kecil (selisih "semua" − program lain akan membukanya).
     * Persen hanya bila pembilang & denominator lolos.
     */
    private function rows(KpiReport $report, Collection $selected, CarbonImmutable $cutoff): array
    {
        $computed = $report->compute($selected, $cutoff);
        $raw = $computed['metrics'];
        $min = (int) config('bukajalan.reporting.min_cell');
        $small = fn (int $n): bool => $n > 0 && $n < $min;
        $perProgram = $selected->count() > 1 ? $selected->map(fn ($p) => $report->compute([$p], $cutoff)['metrics']) : collect();

        $value = function (string $key) use ($raw, $small, $perProgram): ?int {
            $v = $raw[$key];
            $hidden = $small($v)
                || ($key !== 'attended' && $small($raw['attended'] - $v))
                || ($key === 'first_step_verified' && $small($raw['first_step'] - $v))
                || $perProgram->contains(fn ($m) => $small($m[$key]));

            return $hidden ? null : $v;
        };

        $denominator = $value('attended');
        $targets = config('bukajalan.reporting.targets');

        return [
            'cutoff' => $computed['cutoff'],
            'denominator' => $denominator,
            'programs_without_date' => $computed['programs_without_date'],
            'min_cell' => $min,
            'rows' => collect(self::LABELS)->map(function (string $label, string $key) use ($value, $denominator, $targets) {
                $v = $value($key);

                return [
                    'key' => $key,
                    'label' => $label,
                    'value' => $v,
                    'rate' => ($key !== 'attended' && $v !== null && $denominator) ? round($v / $denominator * 100, 1) : null,
                    'targets' => $targets[$key === 'first_step_verified' ? 'first_step' : $key] ?? null,
                ];
            })->values()->all(),
        ];
    }
}
