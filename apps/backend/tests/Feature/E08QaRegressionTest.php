<?php

/**
 * Regresi temuan review independen bj-qa untuk E08 + kesiapan pilot (8ad0081..0f27169).
 * Ditulis QA sebagai test pembukti bug; kini harus lulus (ADR-018/019, tindak lanjut review).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Actions\AnonymizeUser;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Modules\Reporting\KpiReport;
use App\Support\Backup\BackupService;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => 'qa', 'title' => 'QA', 'status' => 'published', 'starts_at' => now()->addDays(3)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 1, 'status' => 'open']);
    $this->pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $this->pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);
});

function e8Reg(Lab $lab, string $status, int $minutesAgo = 0): Registration
{
    $u = User::factory()->create();
    $r = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => $status,
        'confirmed_at' => $status === 'confirmed' ? now() : null, 'waitlisted_at' => $status === 'waitlisted' ? now()->subMinutes($minutesAgo) : null]);
    if ($status === 'confirmed') {
        Passport::query()->create(['registration_id' => $r->id, 'status' => 'active']);
    }

    return $r;
}

// ---------------------------------------------------------------- AC12: snapshot stabil cut-off

it('[AC12] Opportunity Snapshot per cut-off lampau tidak berubah saat jawaban diperbarui sesudah cut-off', function () {
    $reg = e8Reg($this->lab, 'confirmed');
    $token = sessionFor($reg->user);
    $post = function (string $barrier) use ($reg, $token) {
        app('auth')->forgetGuards();

        return $this->postJson("/api/v1/me/registrations/{$reg->id}/assessments",
            ['answers' => ['opportunity' => 'skill', 'barrier' => $barrier, 'support' => ['mentor']]],
            bffHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()]);
    };

    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00', 'Asia/Jakarta'));
    $post('informasi')->assertCreated();
    $cutoff = CarbonImmutable::parse('2026-12-07 23:59:59', 'Asia/Jakarta')->utc();
    $before = app(KpiReport::class)->snapshot([$this->program], $cutoff)['questions']['barrier'];

    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Jakarta'));
    $post('biaya')->assertOk();
    $after = app(KpiReport::class)->snapshot([$this->program], $cutoff)['questions']['barrier'];

    expect($before['informasi'])->toBe(1)
        ->and($after)->toBe($before); // laporan dengan cut-off 7 Des tidak boleh berubah surut
});

// ---------------------------------------------------------------- AC04: anonimisasi & waitlist

it('[AC04] anonimisasi menghormati BJ_REG_AUTO_PROMOTE=false (tidak mempromosikan waitlist)', function () {
    config(['bukajalan.registration.auto_promote_waitlist' => false]);
    $confirmed = e8Reg($this->lab, 'confirmed');
    $waiting = e8Reg($this->lab, 'waitlisted', 10);

    app(AnonymizeUser::class)($this->pm, $confirmed->user);

    expect($confirmed->fresh()->status)->toBe('cancelled')
        ->and($waiting->fresh()->status)->toBe('waitlisted'); // CancelRegistration juga tidak mempromosikan
});

it('[AC04] anonimisasi tidak mempromosikan waitlist pada program yang tidak tayang (konsisten dengan promosi manual)', function () {
    $confirmed = e8Reg($this->lab, 'confirmed');
    $waiting = e8Reg($this->lab, 'waitlisted', 10);
    $this->program->forceFill(['status' => 'closed', 'starts_at' => now()->subDays(10)])->save();

    app(AnonymizeUser::class)($this->pm, $confirmed->user);

    expect($waiting->fresh()->status)->toBe('waitlisted')
        ->and(DB::table('notification_outbox')->where('template', 'registration.promoted')->count())->toBe(0);
});

it('[AC04] pembatalan oleh staf pada program yang sudah selesai/ditutup tidak mempromosikan waitlist', function () {
    config(['bukajalan.registration.auto_promote_waitlist' => true]);
    $confirmed = e8Reg($this->lab, 'confirmed');
    $waiting = e8Reg($this->lab, 'waitlisted', 10);
    $this->program->forceFill(['status' => 'closed', 'starts_at' => now()->subDays(10)])->save();

    $this->actingAs($this->pm, 'staff')->withSession(['staff.mfa_passed' => true])
        ->post("/admin/registrasi/{$confirmed->id}/batal", ['reason_code' => 'duplikat'])->assertSessionHasNoErrors();

    expect($confirmed->fresh()->status)->toBe('cancelled')
        ->and($waiting->fresh()->status)->toBe('waitlisted'); // promosi manual menolak program non-published
});

// ---------------------------------------------------------------- AC05 setelah aksi admin baru

it('[AC05] peserta yang dibatalkan staf tidak lagi mendapat joining info', function () {
    $confirmed = e8Reg($this->lab, 'confirmed');
    $this->program->forceFill(['joining_info' => 'https://zoom.example/rahasia', 'joining_info_released_at' => now()->subMinute()])->save();
    $token = sessionFor($confirmed->user);

    $this->actingAs($this->pm, 'staff')->withSession(['staff.mfa_passed' => true])
        ->post("/admin/registrasi/{$confirmed->id}/batal", ['reason_code' => 'duplikat'])->assertSessionHasNoErrors();

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$confirmed->id}/joining-info", bffHeaders($token))
        ->assertStatus(403)->assertDontSee('rahasia');
});

// ---------------------------------------------------------------- AC13: ekspor & agenda

it('[AC13] ekspor registrasi tidak terpotong diam-diam di 500 baris', function () {
    $this->lab->forceFill(['capacity' => 1000])->save();
    $users = User::factory()->count(501)->create();
    $rows = $users->map(fn ($u) => ['id' => strtolower((string) Str::ulid()), 'user_id' => $u->id, 'program_id' => $this->program->id,
        'lab_id' => $this->lab->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now()])->all();
    DB::table('registrations')->insert($rows);

    $csv = $this->actingAs($this->pm, 'staff')->withSession(['staff.mfa_passed' => true])
        ->get('/admin/registrasi/ekspor')->assertOk()->streamedContent();

    expect(substr_count(trim($csv), "\n"))->toBe(501); // header + 501 baris
});

it('[AC13] agenda: deskripsi > 240 karakter ditolak validasi (bukan 500)', function () {
    $this->actingAs($this->pm, 'staff')->withSession(['staff.mfa_passed' => true])
        ->post("/admin/program/{$this->program->id}/agenda", [
            'title' => 'Sesi', 'description' => str_repeat('a', 300), 'confirmation_status' => 'tentative',
        ])->assertStatus(302)->assertSessionHasErrors('description');
});

// ---------------------------------------------------------------- AC15: backup

it('[AC15] enkripsi gagal (kunci tidak ada) tidak meninggalkan berkas backup kosong/parsial', function () {
    $dir = storage_path('framework/testing/qa-backup-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($dir);
    File::put($src = $dir.'/plain.sql', 'SELECT 1;');
    config(['bukajalan.backup.key' => null]);

    try {
        expect(fn () => app(BackupService::class)->encryptFile($src, $dir.'/bukajalan-x.sql.gz.enc'))->toThrow(RuntimeException::class);
        expect(is_file($dir.'/bukajalan-x.sql.gz.enc'))->toBeFalse();
    } finally {
        File::deleteDirectory($dir);
    }
});

it('[AC15] backup:restore --database=<NAMA UTAMA beda huruf> ditolak bila server case-insensitive', function () {
    $lctn = (int) DB::selectOne('SELECT @@lower_case_table_names AS v')->v;
    if ($lctn === 0) {
        $this->markTestSkipped('Server MySQL case-sensitive (lower_case_table_names=0).');
    }
    $primary = config('database.connections.mysql.database');
    // Berkas bukan backup: bila guard lolos, restore() dicoba ke DB UTAMA dan gagal di dekripsi
    // (RuntimeException) — tidak ada data yang tersentuh. Bila guard benar, perintah berhenti dengan pesan guard.
    $file = storage_path('framework/testing/qa-dummy.sql.gz.enc');
    File::put($file, 'x');

    try {
        $this->artisan('backup:restore', ['file' => $file, '--database' => strtoupper($primary)])
            ->expectsOutputToContain('--into-primary')->assertFailed();
    } finally {
        File::delete($file);
    }
});
