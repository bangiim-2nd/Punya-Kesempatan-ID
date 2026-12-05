<?php

namespace App\Modules\Reporting;

use App\Modules\Catalog\Models\Program;
use App\Modules\Participation\Support\CheckInSchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * KPI pilot & VOP (Blueprint §15, AC12, ADR-015).
 *
 * - Kohort/denominator: user unik dengan attendance attended|completed pada program.
 * - Jangkar D+N: tanggal kegiatan `programs.starts_at` (awal hari, Asia/Jakarta).
 * - VOP D+N: COUNT(DISTINCT user_id) laporan self_reported_done yang dikirim dalam
 *   [D+0, D+N] (akhir hari WIB), diverifikasi ≤ cut-off, dan TIDAK dicabut ≤ cut-off.
 *   Registrasi, stempel, dan rencana saja tidak dihitung. Lintas program: dedup user.
 * - Semua hitungan memakai cut-off; data sesudah cut-off diabaikan.
 *
 * Hanya agregat — tidak ada identitas peserta yang keluar dari kelas ini.
 */
final class KpiReport
{
    public const METRICS = ['attended', 'assessed', 'completed', 'action_plan', 'first_step', 'first_step_verified', 'vop'];

    /**
     * @param  iterable<Program>  $programs
     * @return array{cutoff: string, programs_without_date: int, metrics: array<string, int>}
     */
    public function compute(iterable $programs, CarbonImmutable $cutoff): array
    {
        $sets = array_fill_keys(self::METRICS, []);
        $withoutDate = 0;

        foreach ($programs as $program) {
            $withoutDate += $program->starts_at === null ? 1 : 0;
            foreach ($this->usersFor($program->id, $cutoff, $program->starts_at ? CarbonImmutable::instance($program->starts_at) : null) as $metric => $ids) {
                $sets[$metric] += array_fill_keys($ids, true); // dedup user lintas program
            }
        }

        return [
            'cutoff' => $cutoff->utc()->toIso8601ZuluString(),
            'programs_without_date' => $withoutDate,
            'metrics' => array_map('count', $sets),
        ];
    }

    /** @return array<string, list<string>> user_id per metrik untuk satu program (internal saja). */
    private function usersFor(string $programId, CarbonImmutable $cutoff, ?CarbonImmutable $eventDate): array
    {
        $tz = config('bukajalan.display_timezone', 'Asia/Jakarta');
        $anchor = $eventDate?->setTimezone($tz)->startOfDay();
        $ids = fn (Builder $q): array => $q->distinct()->pluck('r.user_id')->all();
        $attended = fn (): Builder => $this->attended($programId, $cutoff);

        $out = [
            'attended' => $ids($attended()),
            'assessed' => $ids($attended()
                ->whereExists(fn ($q) => $q->from('assessments as s')->whereColumn('s.registration_id', 'r.id')->where('s.submitted_at', '<=', $cutoff))),
            'completed' => $ids($attended()->where('a.status', 'completed')->where('a.completed_at', '<=', $cutoff)),
            'action_plan' => $ids($attended()
                ->whereExists(fn ($q) => $q->from('action_plans as ap')->join('passports as p', 'p.id', '=', 'ap.passport_id')
                    ->whereColumn('p.registration_id', 'r.id')->where('ap.created_at', '<=', $cutoff))),
            'first_step' => [], 'first_step_verified' => [], 'vop' => [],
        ];

        if ($anchor === null) {
            return $out; // indikator D+N butuh tanggal kegiatan
        }

        $start = $anchor->utc();
        $firstStepEnd = self::min($anchor->addDays((int) config('bukajalan.reporting.first_step_days'))->endOfDay()->utc(), $cutoff);
        $vopEnd = self::min($anchor->addDays((int) config('bukajalan.reporting.vop_window_days'))->endOfDay()->utc(), $cutoff);

        $done = fn (CarbonImmutable $end, bool $verified) => function ($q) use ($start, $end, $verified, $cutoff) {
            $q->from('progress_updates as pu')
                ->join('action_plans as ap', 'ap.id', '=', 'pu.action_plan_id')
                ->join('passports as p', 'p.id', '=', 'ap.passport_id')
                ->whereColumn('p.registration_id', 'r.id')
                ->where('pu.reported_status', 'self_reported_done')
                ->whereBetween('pu.submitted_at', [$start, $end]);
            if ($verified) {
                $this->verifiedOutcome($q, $cutoff);
            }
        };

        $out['first_step'] = $ids($attended()->whereExists($done($firstStepEnd, false)));
        $out['first_step_verified'] = $ids($attended()->whereExists($done($firstStepEnd, true)));
        $out['vop'] = $ids($attended()->whereExists($done($vopEnd, true)));

        return $out;
    }

    /**
     * Opportunity Snapshot (D2 §A): hitungan mentah per pilihan Check-In untuk program terpilih,
     * kiriman pertama ≤ cut-off. Teks bebas TIDAK pernah diagregasi. Supresi di controller.
     *
     * @param  iterable<Program>  $programs
     * @return array{respondents: int, per_program: list<int>, questions: array<string, array<string, int>>}
     */
    public function snapshot(iterable $programs, CarbonImmutable $cutoff): array
    {
        $questions = CheckInSchema::aggregatable();
        $counts = array_map(fn ($q) => array_fill_keys(array_keys($q['options']), 0), $questions);
        $respondents = 0;
        $perProgram = [];

        foreach ($programs as $program) {
            // Revisi terakhir per asesmen pada/ sebelum cut-off (append-only) → angka lampau stabil.
            $latest = DB::table('assessment_revisions')->where('revised_at', '<=', $cutoff)
                ->select('assessment_id', DB::raw('MAX(revised_at) as at'))->groupBy('assessment_id');
            $rows = DB::table('assessments as s')->join('registrations as r', 'r.id', '=', 's.registration_id')
                ->joinSub($latest, 'lr', 'lr.assessment_id', '=', 's.id')
                ->join('assessment_revisions as ar', fn ($j) => $j->on('ar.assessment_id', '=', 's.id')->on('ar.revised_at', '=', 'lr.at'))
                ->where('r.program_id', $program->id)
                ->where('s.schema_version', CheckInSchema::VERSION)
                ->pluck('ar.answers_json');
            $perProgram[] = $rows->count();
            foreach ($rows as $json) {
                $answers = json_decode($json, true) ?: [];
                $respondents++;
                foreach ($questions as $key => $q) {
                    foreach ((array) ($answers[$key] ?? []) as $value) {
                        if (isset($counts[$key][$value])) {
                            $counts[$key][$value]++;
                        }
                    }
                }
            }
        }

        return ['respondents' => $respondents, 'per_program' => $perProgram, 'questions' => $counts];
    }

    /** Ambang publikasi: sel 1..min-1 disembunyikan (null). Nol tetap nol. */
    public static function suppress(int $n): ?int
    {
        $min = (int) config('bukajalan.reporting.min_cell', 5);

        return $n > 0 && $n < $min ? null : $n;
    }

    private function attended(string $programId, CarbonImmutable $cutoff): Builder
    {
        return DB::table('registrations as r')
            ->join('attendance as a', 'a.registration_id', '=', 'r.id')
            ->where('r.program_id', $programId)
            ->whereIn('a.status', ['attended', 'completed'])
            ->where('a.first_attended_at', '<=', $cutoff); // waktu kejadian, tidak pernah ditimpa
    }

    /** Laporan memiliki verifikasi "verified" ≤ cut-off tanpa "revoked" sesudahnya ≤ cut-off (append-only). */
    private function verifiedOutcome(Builder $q, CarbonImmutable $cutoff): void
    {
        $q->whereExists(fn ($v) => $v->from('verifications as v')
            ->whereColumn('v.progress_update_id', 'pu.id')
            ->where('v.decision', 'verified')
            ->where('v.verified_at', '<=', $cutoff)
            ->whereNotExists(fn ($v2) => $v2->from('verifications as v2')
                ->whereColumn('v2.progress_update_id', 'v.progress_update_id')
                ->where('v2.decision', 'revoked')
                ->whereColumn('v2.verified_at', '>', 'v.verified_at')
                ->where('v2.verified_at', '<=', $cutoff)));
    }

    private static function min(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a->lessThan($b) ? $a : $b;
    }
}
