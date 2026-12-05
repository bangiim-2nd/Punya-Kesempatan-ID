<?php

/**
 * Regresi temuan review independen E07 (bj-qa): awalnya ditulis QA sebagai test pembukti bug,
 * kini harus lulus setelah perbaikan (ADR-014/015/016).
 */

use App\Models\User;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Opportunity\Models\Opportunity;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Reporting\KpiReport;
use App\Support\Privacy\IdentifierDetector;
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
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => 'q0', 'title' => 'QA 00', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta')]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 1, 'status' => 'open']);
    $this->other = Program::query()->create(['product_id' => $productId, 'slug' => 'q1', 'title' => 'QA 01', 'status' => 'published']);
    $this->otherLab = Lab::query()->create(['program_id' => $this->other->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 5, 'status' => 'open']);
});

function qaStaff(string $role, string $scopeType, ?string $scopeId, ?User $u = null): User
{
    $u ??= User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);

    return $u;
}

function qaReg(Lab $lab, string $status = 'confirmed', ?User $u = null): Registration
{
    $u ??= User::factory()->create();
    $reg = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => $status,
        'confirmed_at' => $status === 'confirmed' ? now() : null, 'waitlisted_at' => $status === 'waitlisted' ? now() : null]);
    if ($status === 'confirmed') {
        Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    }

    return $reg;
}

function qaConnectActive(Registration $reg): int
{
    return DB::table('passport_stamps')
        ->join('mission_definitions', 'mission_definitions.id', '=', 'passport_stamps.mission_definition_id')
        ->join('passports', 'passports.id', '=', 'passport_stamps.passport_id')
        ->where('passports.registration_id', $reg->id)
        ->where('mission_definitions.code', 'connect')->whereNull('passport_stamps.revoked_at')->count();
}

// --------------------------------------------------------------- AC07 ----

it('regresi AC07: fasilitator yang juga terdaftar sebagai peserta tidak boleh menerbitkan Connect untuk dirinya sendiri', function () {
    $self = User::factory()->create();
    $reg = qaReg($this->lab, 'confirmed', $self);
    qaStaff('facilitator', 'lab', $this->lab->id, $self);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended', 'confirm_connect' => true]);

    // Analog ReviewProgress ("Tidak boleh memverifikasi laporan sendiri").
    expect(qaConnectActive($reg))->toBe(0)
        ->and(DB::table('attendance')->where('registration_id', $reg->id)->count())->toBe(0);
});

it('regresi AC07: koreksi kehadiran menjadi absent tidak boleh meninggalkan stempel Connect aktif', function () {
    qaStaff('facilitator', 'lab', $this->lab->id);
    $reg = qaReg($this->lab);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended', 'confirm_connect' => true])->assertSessionHasNoErrors();
    expect(qaConnectActive($reg))->toBe(1);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'absent']);

    // Koreksi ditolak (Connect harus dicabut lewat RevokeStamp oleh program manager).
    $status = DB::table('attendance')->where('registration_id', $reg->id)->value('status');
    expect($status === 'absent' && qaConnectActive($reg) === 1)->toBeFalse();
});

// --------------------------------------------------------------- AC12 ----

it('regresi AC12: laporan dengan cut-off lampau tidak berubah ketika Connect dikonfirmasi sesudah cut-off', function () {
    qaStaff('facilitator', 'lab', $this->lab->id);
    $reg = qaReg($this->lab);

    $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00', 'Asia/Jakarta'));
    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended'])->assertSessionHasNoErrors();

    $cutoff = CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta')->endOfDay()->utc();
    $before = app(KpiReport::class)->compute(collect([$this->program->fresh()]), $cutoff)['metrics']['attended'];

    // 6 Jan 2027: fasilitator menekan "Konfirmasi Connect" (UI mengirim ulang status attended).
    $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00', 'Asia/Jakarta'));
    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended', 'confirm_connect' => true])->assertSessionHasNoErrors();

    $after = app(KpiReport::class)->compute(collect([$this->program->fresh()]), $cutoff)['metrics']['attended'];

    expect($before)->toBe(1)->and($after)->toBe(1);
});

it('AC11/AC12: anchor D+7/D+30/D+90 untuk kegiatan 19 Des 2026 WIB', function () {
    $anchor = CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta')->setTimezone('Asia/Jakarta')->startOfDay();
    expect($anchor->addDays(7)->toDateString())->toBe('2026-12-26')
        ->and($anchor->addDays(30)->toDateString())->toBe('2027-01-18')
        ->and($anchor->addDays(90)->toDateString())->toBe('2027-03-19');
});

// --------------------------------------------------------------- AC08 ----

it('AC08: pencabutan verifikasi lewat endpoint review berfungsi dan rencana kembali perlu revisi', function () {
    $officer = qaStaff('follow_up_officer', 'lab', $this->lab->id);
    $reg = qaReg($this->lab);
    $passport = Passport::query()->where('registration_id', $reg->id)->firstOrFail();
    $plan = ActionPlan::query()->forceCreate(['passport_id' => $passport->id, 'version' => 1, 'goal' => 'G', 'action' => 'A',
        'status' => 'active', 'progress_status' => 'self_reported_done']);
    $pu = ProgressUpdate::query()->forceCreate(['action_plan_id' => $plan->id, 'reporter_id' => $reg->user_id, 'reported_status' => 'self_reported_done', 'submitted_at' => now()]);

    $this->post('/admin/review', ['progress_update_id' => $pu->id, 'decision' => 'verified'])->assertSessionHasNoErrors();
    // Laporan terverifikasi hilang dari antrean → UI tidak punya jalur untuk mencabut (temuan MAJOR).
    $this->get('/admin/review')->assertInertia(fn (Assert $p) => $p->has('queue', 0));

    $this->post('/admin/review', ['progress_update_id' => $pu->id, 'decision' => 'revoked', 'reason_code' => 'bukti_tidak_valid'])->assertSessionHasNoErrors();
    expect($plan->fresh()->progress_status)->toBe('needs_revision')
        ->and(DB::table('verifications')->where('progress_update_id', $pu->id)->orderByDesc('verified_at')->value('decision'))->toBe('revoked');
    expect($officer->id)->not->toBe($reg->user_id);
});

// --------------------------------------------------------------- AC04 ----

it('regresi AC04: menaikkan kapasitas lab pada program yang diarsipkan tidak boleh mempromosikan daftar tunggu', function () {
    qaStaff('program_manager', 'program', $this->program->id);
    qaReg($this->lab);
    $waiting = qaReg($this->lab, 'waitlisted');
    $this->program->forceFill(['status' => 'archived'])->save();

    $this->put('/admin/lab/'.$this->lab->id, ['capacity' => 2, 'status' => 'open'])->assertSessionHasNoErrors();

    // ConfirmRegistration meng-expire pending bila program tidak published; promosi tidak konsisten.
    expect($waiting->fresh()->status)->not->toBe('confirmed');
});

// --------------------------------------------------------------- AC05 ----

it('regresi AC05: PUT program tanpa field release_joining_info tidak membatalkan rilis link', function () {
    qaStaff('program_manager', 'program', $this->program->id);
    $this->put('/admin/program/'.$this->program->id, ['status' => 'published', 'joining_info' => 'https://zoom.example/j/1', 'release_joining_info' => true])
        ->assertSessionHasNoErrors();
    expect($this->program->fresh()->joining_info_released_at)->not->toBeNull();

    $this->put('/admin/program/'.$this->program->id, ['status' => 'published'])->assertSessionHasNoErrors();

    expect($this->program->fresh()->joining_info_released_at)->not->toBeNull();
});

// --------------------------------------------------------------- AC13 ----

it('AC13: IDOR lintas program ditolak untuk opportunity transition, issue update, dan akses non-super-admin', function () {
    $foreignOpp = Opportunity::query()->create(['program_id' => $this->other->id, 'category' => 'skill', 'title' => 'X',
        'source_url' => 'https://m.example', 'eligibility' => 'E', 'cost_info' => 'Gratis', 'status' => 'in_review']);
    $issueId = strtolower((string) Str::ulid());
    DB::table('issue_logs')->insert(['id' => $issueId, 'program_id' => $this->other->id, 'issue_summary' => 'isu', 'status' => 'open']);
    $victim = RoleAssignment::query()->create(['user_id' => User::factory()->create()->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->otherLab->id]);

    qaStaff('program_manager', 'program', $this->program->id);

    $this->post('/admin/peluang/'.$foreignOpp->id.'/status', ['to' => 'published'])->assertNotFound();
    $this->put('/admin/isu/'.$issueId, ['issue_summary' => 'ubah', 'status' => 'done'])->assertNotFound();
    $this->delete('/admin/akses/role/'.$victim->id)->assertForbidden();
    $this->get('/admin/registrasi?program='.$this->other->id.'&lab='.$this->otherLab->id)
        ->assertInertia(fn (Assert $p) => $p->where('filters.program', $this->program->id)->has('rows', 0));

    expect($foreignOpp->fresh()->status)->toBe('in_review')
        ->and(DB::table('issue_logs')->where('id', $issueId)->value('status'))->toBe('open')
        ->and(RoleAssignment::query()->whereKey($victim->id)->exists())->toBeTrue();
});

it('AC13: research viewer ber-scope program tidak bisa mengekspor program lain; ekspor diaudit', function () {
    qaStaff('research_viewer', 'program', $this->program->id);
    $this->get('/admin/laporan/ekspor?program='.$this->other->id)->assertNotFound();
    $this->get('/admin/laporan/ekspor?program='.$this->program->id)->assertOk();
    expect(DB::table('audit_logs')->where('action', 'report.exported')->count())->toBe(1);
});

// --------------------------------------------------------- privasi isu ----

it('regresi privasi (minor): NIK 16 digit dengan pemisah spasi/titik/strip terdeteksi', function (string $text) {
    expect(IdentifierDetector::find($text))->not->toBeNull();
})->with(['NIK 3201 2345 6789 0001', 'KK 3201.2345.6789.0001', 'nik: 3201-2345-6789-0001']); // bj-guardrail-ignore: data uji — memastikan NIK DITOLAK detektor, bukan field NIK
