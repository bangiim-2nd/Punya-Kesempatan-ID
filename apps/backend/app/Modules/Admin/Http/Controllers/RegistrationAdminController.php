<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Registration\Actions\CancelRegistration;
use App\Modules\Registration\Actions\PromoteWaitlist;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Registrasi untuk program manager ter-scope (§14 "filter per lab, verifikasi status, waitlist,
 * cancel, export terbatas").
 * - Email disamarkan di layar; ekspor TANPA email (nama, lab, status, tanggal, posisi waitlist).
 * - Pembatalan oleh staf: kode alasan terstruktur, diaudit, tidak terikat batas waktu peserta;
 *   waitlist dipromosikan otomatis sesuai konfigurasi (CancelRegistration).
 * - Promosi waitlist manual hanya untuk program published (FIFO, kuota atomik).
 */
class RegistrationAdminController extends Controller
{
    public const CANCEL_REASONS = [
        'permintaan_peserta' => 'Atas permintaan peserta',
        'duplikat' => 'Pendaftaran ganda',
        'tidak_memenuhi_syarat' => 'Tidak memenuhi kriteria peserta',
        'operasional' => 'Keputusan operasional penyelenggara',
    ];

    public function index(Request $request, AuditLogger $audit): Response
    {
        $staff = $request->user('staff');
        [$programs, $program, $filters] = $this->resolve($request);
        $rows = $this->rows($program, $filters);

        $audit->record($staff->id, 'pii.viewed', 'program', $program->id, ['view' => 'registrations', 'count' => $rows->count()]);

        return Inertia::render('Registrations', [
            'programs' => $programs->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'labs' => $p->labs->map->only(['id', 'title'])])->values(),
            'filters' => ['program' => $program->id, 'lab' => $filters['lab'] ?? null, 'status' => $filters['status'] ?? null],
            'programPublished' => $program->status === 'published',
            'cancelReasons' => self::CANCEL_REASONS,
            'waitlistByLab' => Registration::query()->where('program_id', $program->id)->where('status', Registration::WAITLISTED)
                ->selectRaw('lab_id, COUNT(*) as n')->groupBy('lab_id')->pluck('n', 'lab_id'),
            'limited' => $rows->count() >= 500,
            'rows' => $rows->map(fn (Registration $r) => [
                'id' => $r->id,
                'name' => $r->user->name,
                'email' => StaffScope::maskEmail($r->user->email),
                'lab' => $r->lab->title,
                'status' => $r->status,
                'waitlist_position' => $r->waitlist_position,
                'created_at' => $r->created_at?->toIso8601ZuluString(),
            ]),
        ]);
    }

    public function cancel(Request $request, string $id, CancelRegistration $cancel, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['reason_code' => ['required', Rule::in(array_keys(self::CANCEL_REASONS))]]);
        $registration = $this->scopedRegistration($request, $id);
        $previous = $registration->status;

        try {
            $cancel($registration->id, byStaff: true);
        } catch (ApiException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        $audit->record($request->user('staff')->id, 'registration.cancelled_by_staff', 'registration', $registration->id, [
            'reason_code' => $data['reason_code'], 'previous_status' => $previous,
        ]);

        return back()->with('success', 'Registrasi dibatalkan. Peserta menerima pemberitahuan email.');
    }

    public function promote(Request $request, string $labId, PromoteWaitlist $promote, AuditLogger $audit): RedirectResponse
    {
        $lab = Lab::query()->findOrFail($labId);
        $program = StaffScope::programs($request->user('staff'), 'program_manager')->whereKey($lab->program_id)->firstOrFail();
        if (! PromoteWaitlist::programAllowsPromotion($lab)) {
            return back()->withErrors(['action' => 'Promosi daftar tunggu hanya untuk program yang tayang dan kegiatannya belum dimulai.']);
        }

        $promoted = $promote($lab->id);
        $audit->record($request->user('staff')->id, 'lab.waitlist_promoted', 'lab', $lab->id, ['count' => $promoted]);

        return back()->with('success', $promoted > 0 ? "{$promoted} peserta daftar tunggu dikonfirmasi." : 'Tidak ada kursi kosong atau daftar tunggu.');
    }

    /** Ekspor terbatas untuk operasional (mis. daftar hadir): tanpa email/kontak, diaudit. */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        [, $program, $filters] = $this->resolve($request);
        $rows = $this->rows($program, $filters, limit: null); // ekspor lengkap (tidak dipotong 500)

        $audit->record($request->user('staff')->id, 'registration.exported', 'program', $program->id, ['count' => $rows->count(), 'view' => 'registrations']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['nama', 'lab', 'status', 'posisi_daftar_tunggu', 'terdaftar_wib']);
            foreach ($rows as $r) {
                fputcsv($out, [self::csvSafe($r->user->name), self::csvSafe($r->lab->title), $r->status, $r->waitlist_position ?? '',
                    $r->created_at?->setTimezone('Asia/Jakarta')->format('Y-m-d H:i')]);
            }
            fclose($out);
        }, 'registrasi-'.$program->slug.'-'.now('Asia/Jakarta')->format('Ymd-Hi').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }

    /** @return array{0: Collection<int, Program>, 1: Program, 2: array<string, mixed>} */
    private function resolve(Request $request): array
    {
        $programs = StaffScope::programs($request->user('staff'), 'program_manager')->with('labs:id,program_id,title')->orderBy('slug')->get();
        abort_if($programs->isEmpty(), 403, 'Bukan program manager.');

        $filters = $request->validate([
            'program' => ['nullable', 'string', 'size:26'],
            'lab' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(['pending_verification', 'confirmed', 'waitlisted', 'expired', 'cancelled'])],
        ]);

        return [$programs, $programs->firstWhere('id', $filters['program'] ?? null) ?? $programs->first(), $filters];
    }

    /** @return Collection<int, Registration> */
    private function rows(Program $program, array $filters, ?int $limit = 500): Collection
    {
        $rows = Registration::query()
            ->where('program_id', $program->id)
            ->when($filters['lab'] ?? null, fn ($q, $lab) => $q->where('lab_id', $lab))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with(['user:id,name,email', 'lab:id,title'])
            ->orderByRaw("FIELD(status, 'confirmed', 'waitlisted', 'pending_verification', 'cancelled', 'expired')")
            ->orderBy('waitlisted_at')
            ->orderBy('created_at')
            ->when($limit, fn ($q, $n) => $q->limit($n))
            ->get();

        // Posisi daftar tunggu per lab (FIFO menurut waitlisted_at), sama dengan urutan promosi.
        $positions = Registration::query()->where('program_id', $program->id)->where('status', Registration::WAITLISTED)
            ->orderBy('waitlisted_at')->orderBy('id')->get(['id', 'lab_id'])
            ->groupBy('lab_id')->flatMap(fn ($g) => $g->values()->mapWithKeys(fn ($r, $i) => [$r->id => $i + 1]));
        $rows->each(fn (Registration $r) => $r->setAttribute('waitlist_position', $positions[$r->id] ?? null));

        return $rows;
    }

    private function scopedRegistration(Request $request, string $id): Registration
    {
        $registration = Registration::query()->findOrFail($id);
        StaffScope::programs($request->user('staff'), 'program_manager')->whereKey($registration->program_id)->firstOrFail();

        return $registration;
    }

    /** Cegah formula injection di spreadsheet (=, +, -, @). */
    private static function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r|%]/', ltrim($value, " \t")) ? "'".$value : $value;
    }
}
