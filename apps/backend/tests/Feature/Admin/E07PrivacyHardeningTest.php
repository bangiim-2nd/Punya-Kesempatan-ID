<?php

/**
 * Regresi temuan review bj-privacy-guard E07 (M1–M5, N1–N9) — ADR-014/015/016.
 */

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Identity\Support\Totp;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta')]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 100, 'status' => 'open']);
    $this->program2 = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta')]);
    $this->lab2 = Lab::query()->create(['program_id' => $this->program2->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 100, 'status' => 'open']);
});

function phStaff(string $role, string $scopeType, ?string $scopeId, bool $act = true, array $attrs = []): User
{
    $u = User::factory()->create($attrs);
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    if ($act) {
        test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);
    }

    return $u;
}

function phMfa(User $u): string
{
    $secret = Totp::generateSecret();
    DB::table('staff_mfa')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $u->id, 'secret' => encrypt($secret, false), 'confirmed_at' => now()]);

    return $secret;
}

function phCode(User $u): string
{
    $code = strtolower(Str::random(10));
    DB::table('staff_recovery_codes')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $u->id, 'code_hash' => hash('sha256', $code)]);

    return $code;
}

/** Peserta hadir (kohort KPI) pada lab; opsional asesmen terisi. */
function phAttendee(Lab $lab, bool $assessed = false): void
{
    $u = User::factory()->create();
    $reg = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    $at = CarbonImmutable::parse('2026-12-19 12:00', 'Asia/Jakarta')->utc();
    DB::table('attendance')->insert(['id' => strtolower((string) Str::ulid()), 'registration_id' => $reg->id, 'session_key' => 'online-lab',
        'status' => 'attended', 'recorded_at' => $at, 'first_attended_at' => $at]);
    if ($assessed) {
        DB::table('assessments')->insert(['id' => strtolower((string) Str::ulid()), 'registration_id' => $reg->id, 'schema_version' => 'v1',
            'answers_json' => '{}', 'submitted_at' => $at]);
    }
}

// ------------------------------------------------------- M1 history ----

it('mengenkripsi history Inertia di halaman admin dan membersihkannya saat logout', function () {
    phStaff('facilitator', 'lab', $this->lab->id);

    $this->get('/admin/kehadiran', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
        ->assertOk()->assertJsonPath('encryptHistory', true);

    $this->post('/admin/keluar')->assertRedirect('/admin/masuk')->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
    expect(DB::table('audit_logs')->where('action', 'staff.logout')->count())->toBe(1);
});

// ------------------------------------------------ N3/N5/N8 sesi & header ----

it('memasang header keamanan juga di halaman masuk admin', function () {
    $this->get('/admin/masuk')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($this->get('/admin/masuk')->headers->get('Cache-Control'))->toContain('no-store');
});

it('mengakhiri sesi staf setelah batas absolut', function () {
    phStaff('facilitator', 'lab', $this->lab->id);
    $this->withSession(['staff.mfa_passed' => true, 'staff.authenticated_at' => now()->getTimestamp()]);
    $this->get('/admin')->assertOk();

    $this->travel(481)->minutes();
    $this->get('/admin')->assertRedirect('/admin/masuk');
});

it('tidak membagikan role sebelum MFA lolos', function () {
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'super_admin', 'scope_type' => 'global']);
    phMfa($u);
    $this->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => false]);

    $this->get('/admin/mfa')->assertOk()->assertInertia(fn (Assert $p) => $p->where('staff.roles', []));
});

// ------------------------------------------------- M4 token & kredensial ----

it('token undangan staf tidak dapat dipakai di reset sandi peserta, dan akun staf tidak menerima reset peserta', function () {
    config(['bukajalan.login_method' => 'password']);
    $staff = phStaff('program_manager', 'program', $this->program->id, false, ['email' => 'pm@example.test']);
    $staffToken = app(TokenService::class)->issue($staff, 'staff_invite');
    $resetToken = app(TokenService::class)->issue($staff, 'password_reset');

    $this->postJson('/api/v1/auth/password/reset', ['token' => $staffToken, 'password' => 'SandiLemah2026'], bffHeaders())->assertStatus(422);
    $this->postJson('/api/v1/auth/password/reset', ['token' => $resetToken, 'password' => 'SandiLemah2026'], bffHeaders())->assertStatus(422);
    expect($staff->fresh()->password)->toBeNull();

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'pm@example.test'], bffHeaders())->assertStatus(202);
    expect(DB::table('notification_outbox')->where('event_key', 'like', 'auth.password_reset:%')->count())->toBe(0);

    // Token staf hanya diterima di /admin/atur-sandi.
    $this->post('/admin/atur-sandi', ['token' => $staffToken, 'password' => 'SandiStaf2026x', 'password_confirmation' => 'SandiStaf2026x'])
        ->assertRedirect('/admin/masuk');
    expect($staff->fresh()->password)->not->toBeNull();
});

it('peserta bersandi yang menjadi staf wajib atur sandi baru via undangan staf', function () {
    $participant = User::factory()->create(['email' => 'peserta.jadi.staf@example.test']);
    $participant->forceFill(['password' => 'sandiPeserta123'])->save();

    $this->artisan('staff:invite', ['email' => 'peserta.jadi.staf@example.test', 'name' => 'X', 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id])
        ->assertSuccessful();

    expect($participant->fresh()->password)->toBeNull()
        ->and(DB::table('notification_outbox')->where('event_key', 'like', 'staff.invite:'.$participant->id.':%')->count())->toBe(1);
});

// ----------------------------------------------- M3 step-up & break-glass ----

it('memberi role wajib step-up MFA; self-assign role data peserta wajib alasan break-glass', function () {
    $admin = phStaff('super_admin', 'global', null, true, ['email' => 'sa@example.test']);
    $secret = phMfa($admin);
    $base = ['role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id];

    $this->post('/admin/akses/role', $base + ['email' => 'baru@example.test', 'name' => 'Baru', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/akses/role', $base + ['email' => 'sa@example.test', 'name' => 'SA', 'code' => phCode($admin)])->assertSessionHasErrors('break_glass_reason');
    expect(RoleAssignment::query()->where('role', 'program_manager')->count())->toBe(0);

    $this->post('/admin/akses/role', $base + ['email' => 'sa@example.test', 'name' => 'SA', 'code' => phCode($admin), 'break_glass_reason' => 'insiden_layanan'])
        ->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', 'role.break_glass')->where('actor_id', $admin->id)->value('safe_metadata'))->toContain('insiden_layanan');
});

// ------------------------------------------------------ M5 MFA ----

it('reset MFA mengosongkan sandi target dan mengirim undangan ulang (anti-TOFU)', function () {
    $admin = phStaff('super_admin', 'global', null);
    $secret = phMfa($admin);
    $target = phStaff('program_manager', 'program', $this->program->id, false);
    $target->forceFill(['password' => 'SandiStaf2026x'])->save();
    phMfa($target);

    $this->post("/admin/akses/mfa-reset/{$target->id}", ['code' => phCode($admin)])->assertSessionHasNoErrors();
    expect($target->fresh()->password)->toBeNull()
        ->and(DB::table('notification_outbox')->where('event_key', 'like', 'staff.invite:'.$target->id.':%')->count())->toBe(1);
});

it('mengunci MFA setelah kegagalan harian berulang dan mengaudit kegagalan', function () {
    config(['bukajalan.admin.mfa_daily_failure_limit' => 3]);
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'super_admin', 'scope_type' => 'global']);
    $secret = phMfa($u);
    $this->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => false]);

    foreach (range(1, 3) as $_) {
        $this->post('/admin/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
    }
    $this->travel(11)->minutes(); // lewat rate limit 10 menit, tetapi masih dalam 24 jam
    $this->post('/admin/mfa', ['code' => Totp::code($secret, Totp::step())])->assertSessionHasErrors('code');

    expect(session('staff.mfa_passed'))->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'staff.mfa_failed')->count())->toBe(3);
});

// ------------------------------------------------------ M2 laporan ----

it('supresi komplementer: selisih kecil terhadap denominator ikut disembunyikan', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'Asia/Jakarta'));
    phStaff('program_manager', 'program', $this->program->id);
    foreach (range(1, 8) as $i) {
        phAttendee($this->lab, assessed: $i <= 7); // hadir 8, asesmen 7 → 1 orang tanpa asesmen
    }

    $this->get('/admin/laporan?program='.$this->program->id)->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('report.denominator', 8)
            ->where('report.rows.1.key', 'assessed')->where('report.rows.1.value', null));
});

it('agregat lintas program menyembunyikan metrik bila tepat satu program memiliki sel kecil', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'Asia/Jakarta'));
    phStaff('research_viewer', 'global', null);
    foreach (range(1, 10) as $_) {
        phAttendee($this->lab);
    }
    foreach (range(1, 3) as $_) {
        phAttendee($this->lab2);
    }

    $this->get('/admin/laporan?program=all')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('report.denominator', null)->where('report.rows.0.value', null));
});

it('cut-off untuk peran agregat-saja dibulatkan ke akhir bulan yang sudah lewat', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'Asia/Jakarta'));
    phStaff('research_viewer', 'global', null);

    $this->get('/admin/laporan?program=all&cutoff=2027-02-10')
        ->assertInertia(fn (Assert $p) => $p->where('report.cutoff', '2027-02-28T16:59:59Z')->where('monthly_cutoff', true));
    $this->get('/admin/laporan?program=all&cutoff=2027-03-14')
        ->assertInertia(fn (Assert $p) => $p->where('report.cutoff', '2027-02-28T16:59:59Z'));

    $this->get('/admin/laporan/ekspor?program=all&cutoff=2027-02-10')->assertOk();
    expect(DB::table('audit_logs')->where('action', 'report.exported')->value('safe_metadata'))->toContain('2027-02-28');
});

// ------------------------------------------------------ N7 teks bebas ----

it('teks isu yang ditolak tidak di-flash kembali ke sesi', function () {
    phStaff('program_manager', 'program', $this->program->id);
    $this->post('/admin/isu', ['program_id' => $this->program->id, 'issue_summary' => 'Peserta ani@contoh.id gagal login'])
        ->assertSessionHasErrors('issue_summary');

    expect(session()->getOldInput('issue_summary'))->toBeNull();
});
