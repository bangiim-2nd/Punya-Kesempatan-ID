<?php

/**
 * E07-c — KPI & VOP (§15). AC12: VOP dedup user, tanpa milestone dicabut / tanpa verifikasi,
 * hanya peserta hadir, dalam window D+30 dan cut-off. AC13: scope & ekspor diaudit.
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Reporting\KpiReport;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    config(['bukajalan.reporting.min_cell' => 1]);
    $productId = Product::query()->value('id');
    // Kegiatan 19 Des 2026 (WIB) → D+7 = 26 Des, D+30 = 18 Jan 2027.
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta')]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 100, 'status' => 'open']);
    $this->program2 = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2027-01-09 09:00', 'Asia/Jakarta')]);
    $this->lab2 = Lab::query()->create(['program_id' => $this->program2->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 100, 'status' => 'open']);
    $this->reviewer = User::factory()->create();
    $this->cutoff = CarbonImmutable::parse('2027-03-01 00:00', 'Asia/Jakarta');
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'Asia/Jakarta'));
});

function krWib(string $t): CarbonImmutable
{
    return CarbonImmutable::parse($t, 'Asia/Jakarta')->utc();
}

/** Peserta terkonfirmasi + paspor; $attendance null = tanpa catatan kehadiran. */
function krAttendee(Lab $lab, ?string $attendance = 'attended', ?User $user = null): Passport
{
    $user ??= User::factory()->create();
    $reg = Registration::query()->forceCreate(['user_id' => $user->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    if ($attendance !== null) {
        DB::table('attendance')->insert(['id' => strtolower((string) Str::ulid()), 'registration_id' => $reg->id, 'session_key' => 'online-lab',
            'status' => $attendance, 'recorded_at' => krWib('2026-12-19 12:00'),
            'first_attended_at' => in_array($attendance, ['attended', 'completed'], true) ? krWib('2026-12-19 12:00') : null,
            'completed_at' => $attendance === 'completed' ? krWib('2026-12-19 12:00') : null]);
    }

    return Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
}

function krPlan(Passport $p): string
{
    $id = strtolower((string) Str::ulid());
    DB::table('action_plans')->where('passport_id', $p->id)->update(['status' => 'superseded']);
    $v = (int) DB::table('action_plans')->where('passport_id', $p->id)->max('version') + 1;
    DB::table('action_plans')->insert(['id' => $id, 'passport_id' => $p->id, 'version' => $v, 'goal' => 'G', 'action' => 'A',
        'status' => 'active', 'progress_status' => 'self_reported_done', 'created_at' => krWib('2026-12-19 11:00'), 'updated_at' => krWib('2026-12-19 11:00')]);

    return $id;
}

function krReport(Passport $p, string $submittedWib, ?string $planId = null): string
{
    $id = strtolower((string) Str::ulid());
    $reporter = DB::table('registrations')->where('id', $p->registration_id)->value('user_id');
    DB::table('progress_updates')->insert(['id' => $id, 'action_plan_id' => $planId ?? krPlan($p), 'reporter_id' => $reporter,
        'reported_status' => 'self_reported_done', 'submitted_at' => krWib($submittedWib)]);

    return $id;
}

function krDecide(string $updateId, string $decision, string $atWib): void
{
    DB::table('verifications')->insert(['id' => strtolower((string) Str::ulid()), 'progress_update_id' => $updateId, 'reviewer_id' => test()->reviewer->id,
        'decision' => $decision, 'verified_at' => krWib($atWib)]);
}

function krKpi(array $programs, ?CarbonImmutable $cutoff = null): array
{
    return app(KpiReport::class)->compute(collect($programs), $cutoff ?? test()->cutoff)['metrics'];
}

// ------------------------------------------------------------------ AC12 ----

it('VOP hanya menghitung outcome terverifikasi, tidak dicabut, peserta hadir, dedup user', function () {
    // A: dua laporan terverifikasi → tetap 1 user.
    $a = krAttendee($this->lab);
    krDecide(krReport($a, '2026-12-22 10:00'), 'verified', '2026-12-23 10:00');
    krDecide(krReport($a, '2027-01-05 10:00'), 'verified', '2027-01-06 10:00');
    // B: terverifikasi lalu dicabut → tidak dihitung.
    $b = krAttendee($this->lab);
    $ub = krReport($b, '2026-12-22 10:00');
    krDecide($ub, 'verified', '2026-12-23 10:00');
    krDecide($ub, 'revoked', '2026-12-24 10:00');
    // C: self-report tanpa verifikasi → hanya "langkah pertama", bukan VOP.
    $c = krAttendee($this->lab);
    krReport($c, '2026-12-21 10:00');
    // D: needs_revision → bukan VOP.
    krDecide(krReport($d = krAttendee($this->lab), '2026-12-21 10:00'), 'needs_revision', '2026-12-22 10:00');
    // E: terverifikasi tetapi tidak hadir (absent) → di luar kohort.
    krDecide(krReport(krAttendee($this->lab, 'absent'), '2026-12-21 10:00'), 'verified', '2026-12-22 10:00');
    // F: hanya registrasi + rencana (tanpa laporan) → tidak dihitung.
    krPlan(krAttendee($this->lab));
    // G: dicabut lalu diverifikasi ulang → dihitung.
    $g = krAttendee($this->lab);
    $ug = krReport($g, '2026-12-22 10:00');
    krDecide($ug, 'verified', '2026-12-23 10:00');
    krDecide($ug, 'revoked', '2026-12-24 10:00');
    krDecide($ug, 'verified', '2026-12-26 10:00');

    $m = krKpi([$this->program]);
    expect($m['attended'])->toBe(6)          // a, b, c, d, f, g (E absent)
        ->and($m['action_plan'])->toBe(6)
        ->and($m['first_step'])->toBe(5)    // a, b, c, d, g
        ->and($m['first_step_verified'])->toBe(2) // a, g
        ->and($m['vop'])->toBe(2);          // a, g
});

it('VOP menghormati window D+30 (WIB) dan cut-off', function () {
    // Dikirim tepat akhir D+30 (18 Jan 23:59 WIB) → masuk.
    krDecide(krReport(krAttendee($this->lab), '2027-01-18 23:59'), 'verified', '2027-01-20 10:00');
    // Dikirim D+31 → tidak masuk.
    krDecide(krReport(krAttendee($this->lab), '2027-01-19 00:01'), 'verified', '2027-01-20 10:00');
    // Dikirim sebelum hari kegiatan → tidak masuk (cohort start).
    krDecide(krReport(krAttendee($this->lab), '2026-12-18 23:00'), 'verified', '2026-12-20 10:00');
    // Diverifikasi setelah cut-off → tidak masuk.
    krDecide(krReport(krAttendee($this->lab), '2026-12-25 10:00'), 'verified', '2027-03-02 10:00');
    // Dicabut setelah cut-off → masih dihitung pada cut-off ini.
    $u = krReport(krAttendee($this->lab), '2026-12-25 10:00');
    krDecide($u, 'verified', '2026-12-26 10:00');
    krDecide($u, 'revoked', '2027-03-05 10:00');

    expect(krKpi([$this->program])['vop'])->toBe(2)
        ->and(krKpi([$this->program], CarbonImmutable::parse('2027-03-10', 'Asia/Jakarta'))['vop'])->toBe(2) // +verifikasi telat, −dicabut
        ->and(krKpi([$this->program], CarbonImmutable::parse('2027-01-10', 'Asia/Jakarta'))['vop'])->toBe(1);
});

it('langkah pertama D+7 dihitung sampai akhir 26 Des WIB', function () {
    krReport(krAttendee($this->lab), '2026-12-26 23:30');
    krReport(krAttendee($this->lab), '2026-12-27 00:30');

    expect(krKpi([$this->program])['first_step'])->toBe(1);
});

it('lintas program mendeduplikasi user dengan window per program', function () {
    $user = User::factory()->create();
    krDecide(krReport(krAttendee($this->lab, 'attended', $user), '2026-12-22 10:00'), 'verified', '2026-12-23 10:00');
    krDecide(krReport(krAttendee($this->lab2, 'completed', $user), '2027-01-12 10:00'), 'verified', '2027-01-13 10:00');
    // Laporan program 01 dikirim 2026-12-30 = sebelum kegiatan 01 → tidak masuk VOP program 01.
    krDecide(krReport(krAttendee($this->lab2), '2026-12-30 10:00'), 'verified', '2026-12-31 10:00');

    expect(krKpi([$this->program, $this->program2]))->toMatchArray(['attended' => 2, 'completed' => 1, 'vop' => 1])
        ->and(krKpi([$this->program2])['vop'])->toBe(1);
});

it('menyembunyikan sel di bawah ambang publikasi', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    expect(KpiReport::suppress(0))->toBe(0)
        ->and(KpiReport::suppress(4))->toBeNull()
        ->and(KpiReport::suppress(5))->toBe(5);
});

// ------------------------------------------------------------- HTTP/AC13 ----

function krReporter(string $role, string $scopeType, ?string $scopeId): User
{
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);

    return $u;
}

it('menampilkan agregat dengan supresi; tanpa nama/email peserta', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    krReporter('program_manager', 'program', $this->program->id);
    foreach (range(1, 6) as $i) {
        $p = krAttendee($this->lab, 'attended', User::factory()->create(['name' => "Peserta Rahasia {$i}", 'email' => "p{$i}@example.test"]));
        if ($i <= 2) {
            krDecide(krReport($p, '2026-12-22 10:00'), 'verified', '2026-12-23 10:00');
        }
    }

    $res = $this->get('/admin/laporan?program='.$this->program->id.'&cutoff=2027-02-01')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Reports')
            ->where('report.denominator', 6)
            ->where('report.rows.0.value', 6)
            ->where('report.rows.6.key', 'vop')->where('report.rows.6.value', null)->where('report.rows.6.rate', null)
            ->has('programs', 1));
    expect($res->getContent())->not->toContain('Peserta Rahasia')->not->toContain('@example.test');
});

it('scope laporan: program lain 404, role tanpa akses laporan 403, super admin global', function () {
    krReporter('program_manager', 'program', $this->program->id);
    $this->get('/admin/laporan?program='.$this->program2->id)->assertNotFound();

    krReporter('facilitator', 'lab', $this->lab->id);
    $this->get('/admin/laporan')->assertForbidden();

    krReporter('super_admin', 'global', null);
    $this->get('/admin/laporan')->assertOk()->assertInertia(fn (Assert $p) => $p->has('programs', 2));
});

it('ekspor CSV berisi agregat tersupresi, no-store, dan diaudit', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    krReporter('research_viewer', 'global', null);
    krAttendee($this->lab, 'attended', User::factory()->create(['name' => 'Nama Unik']));

    $res = $this->get('/admin/laporan/ekspor?program=all&cutoff=2027-02-01')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $res->streamedContent();

    expect($csv)->toContain('VOP D+30')->toContain('<5')->not->toContain('Nama Unik')
        ->and($res->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::table('audit_logs')->where('action', 'report.exported')->count())->toBe(1);
});
