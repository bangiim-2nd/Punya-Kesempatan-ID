<?php

/**
 * Regresi temuan review bj-privacy-guard untuk E08 + kesiapan pilot (ADR-018/019).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Actions\AnonymizeUser;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Participation\Models\Assessment;
use App\Modules\Participation\Support\CheckInSchema;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Support\Backup\BackupService;
use App\Support\Privacy\PrivacyLedger;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    File::delete(PrivacyLedger::path());
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published', 'starts_at' => now()->addDays(10)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 100, 'status' => 'open']);
    $this->program2 = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $this->lab2 = Lab::query()->create(['program_id' => $this->program2->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 100, 'status' => 'open']);
});

afterEach(fn () => File::delete(PrivacyLedger::path()));

function prCheckIn(Lab $lab, string $barrier = 'biaya'): Registration
{
    $u = User::factory()->create();
    $r = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    Assessment::query()->create(['registration_id' => $r->id, 'schema_version' => CheckInSchema::VERSION, 'submitted_at' => now(),
        'answers_json' => ['opportunity' => 'skill', 'barrier' => $barrier, 'support' => ['mentor'], 'january_step' => 'teks']]);

    return $r;
}

function prViewer(): void
{
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'research_viewer', 'scope_type' => 'global']);
    test()->withoutVite()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);
}

// ---------------------------------------------------------- M1 snapshot ----

it('snapshot disembunyikan bila responden baru sejak bulan lalu 1..min-1 (anti-differencing)', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00', 'Asia/Jakarta'));
    foreach (range(1, 6) as $_) {
        prCheckIn($this->lab);
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Jakarta'));
    prCheckIn($this->lab, 'waktu'); // satu orang baru di Desember

    $this->travelTo(CarbonImmutable::parse('2027-01-03 10:00', 'Asia/Jakarta'));
    prViewer();
    $this->get('/admin/laporan?program='.$this->program->id)
        ->assertInertia(fn (Assert $p) => $p->where('snapshot.respondents', null)->where('snapshot.cutoff', '2026-12-31T16:59:59Z'));
});

it('agregat "semua program" snapshot disembunyikan bila ADA program dengan responden kecil', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Jakarta'));
    foreach (range(1, 10) as $_) {
        prCheckIn($this->lab);
    }
    foreach (range(1, 2) as $_) {
        prCheckIn($this->lab2);
    }
    $this->travelTo(CarbonImmutable::parse('2027-01-03 10:00', 'Asia/Jakarta'));
    prViewer();
    $this->get('/admin/laporan?program=all')->assertInertia(fn (Assert $p) => $p->where('snapshot.respondents', null));
});

// ------------------------------------------------- M2/M3 anonimisasi ----

it('anonimisasi membuang catatan bebas petugas di alasan verifikasi dan menulis ledger', function () {
    $r = prCheckIn($this->lab);
    $p = Passport::query()->create(['registration_id' => $r->id, 'status' => 'active']);
    $plan = strtolower((string) Str::ulid());
    DB::table('action_plans')->insert(['id' => $plan, 'passport_id' => $p->id, 'version' => 1, 'goal' => 'G', 'action' => 'A',
        'status' => 'active', 'progress_status' => 'needs_revision', 'created_at' => now(), 'updated_at' => now()]);
    $pu = strtolower((string) Str::ulid());
    DB::table('progress_updates')->insert(['id' => $pu, 'action_plan_id' => $plan, 'reporter_id' => $r->user_id, 'reported_status' => 'self_reported_done', 'submitted_at' => now()]);
    DB::table('verifications')->insert(['id' => strtolower((string) Str::ulid()), 'progress_update_id' => $pu, 'reviewer_id' => User::factory()->create()->id,
        'decision' => 'needs_revision', 'reason' => 'Bukti/keterangan belum cukup — Andi belum kirim bukti magang di PT X', 'verified_at' => now()]);

    app(AnonymizeUser::class)(null, User::query()->find($r->user_id));

    expect(DB::table('verifications')->value('reason'))->toBe('Bukti/keterangan belum cukup')
        ->and(DB::table('assessment_revisions')->pluck('answers_json')->implode(' '))->not->toContain('january_step')
        ->and(collect(PrivacyLedger::entries())->pluck('type')->all())->toContain('anonymized');
});

it('privacy:reapply menerapkan ulang anonimisasi & penarikan consent setelah DB dipulihkan dari backup lama', function () {
    $consents = app(ConsentService::class);
    $deleted = User::factory()->create(['name' => 'Hapus Saya']);
    $optedOut = User::factory()->create();
    $consents->grant($optedOut, 'follow_up');

    app(AnonymizeUser::class)(null, $deleted);
    $consents->withdraw($optedOut, 'follow_up');

    // Simulasi restore dari backup sebelum tindakan di atas: data kembali seperti semula.
    $deleted->forceFill(['name' => 'Hapus Saya', 'status' => 'active'])->save();
    DB::table('consents')->where('user_id', $optedOut->id)->update(['withdrawn_at' => null]);

    $this->artisan('privacy:reapply')->assertSuccessful();

    expect($deleted->fresh()->status)->toBe('deleted')
        ->and($deleted->fresh()->name)->toBe('Peserta dihapus')
        ->and($consents->hasActive($optedOut, 'follow_up'))->toBeFalse();

    // Opt-in ulang SETELAH penarikan tercatat tetap dihormati.
    $this->travel(1)->minutes();
    $consents->grant($optedOut, 'follow_up');
    $this->artisan('privacy:reapply')->assertSuccessful();
    expect($consents->hasActive($optedOut, 'follow_up'))->toBeTrue();
});

// ------------------------------------------------------- M4/m6 backup ----

it('backup:restore menolak nama DB tidak sah sebelum DDL dan target yang sudah berisi tabel', function () {
    $dir = storage_path('framework/testing/bk-'.bin2hex(random_bytes(3)));
    File::ensureDirectoryExists($dir);
    File::put($file = $dir.'/x.sql.gz.enc', 'BJBK1');

    $this->artisan('backup:restore', ['file' => $file, '--database' => 'nama-tidak-sah;DROP'])->assertFailed();
    // Target berisi tabel (database test itu sendiri, beda nama dari primary bila dibandingkan case-insensitive → ditolak sebagai primary).
    $this->artisan('backup:restore', ['file' => $file, '--database' => 'mysql'])->assertFailed(); // skema sistem berisi tabel
    File::deleteDirectory($dir);
});

it('backup gagal (mysqldump tidak ada) tidak meninggalkan berkas parsial maupun berkas sementara', function () {
    $dir = storage_path('framework/testing/bk-'.bin2hex(random_bytes(3)));
    config(['bukajalan.backup.key' => BackupService::generateKey(), 'bukajalan.backup.path' => $dir,
        'bukajalan.backup.mysqldump_path' => 'mysqldump-tidak-ada-'.bin2hex(random_bytes(2))]);

    expect(fn () => app(BackupService::class)->create())->toThrow(RuntimeException::class);
    expect(File::glob($dir.'/*'))->toBe([])
        ->and(File::glob(storage_path('app/private/backup-tmp').'/cnf-*'))->toBe([]);
    File::deleteDirectory($dir);
});
