<?php

/**
 * AC04 — Dua request bersamaan untuk satu slot terakhir tidak keduanya confirmed.
 *
 * Dijalankan dengan proses PHP TERPISAH (koneksi MySQL berbeda) yang dilepas serentak.
 * Folder ini memakai DatabaseTruncation, bukan RefreshDatabase, karena data di dalam
 * transaksi test tidak terlihat oleh proses lain. WAJIB MySQL/InnoDB (row lock).
 */

use App\Models\User;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Registration\Models\Registration;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);

    $this->program = Program::query()->create([
        'product_id' => Product::query()->value('id'), 'slug' => '00', 'title' => 'Buka Jalan 00', 'status' => 'published',
    ]);
});

/** @return list<string> status hasil setiap proses */
function confirmConcurrently(array $registrationIds): array
{
    $startAt = microtime(true) + 1.5; // beri waktu semua proses selesai bootstrap
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => config('database.connections.mysql.database'),
        'BFF_SERVICE_SECRET' => config('bukajalan.bff_service_secret'),
        'BJ_PORTAL_URL' => config('bukajalan.portal_url'),
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ];

    $processes = array_map(function (string $id) use ($startAt, $env) {
        $p = new Process([PHP_BINARY, base_path('tests/Support/run-registration-action.php'), 'confirm', $id, (string) $startAt], base_path(), $env, null, 60);
        $p->start();

        return $p;
    }, $registrationIds);

    return array_map(function (Process $p) {
        $p->wait();
        expect($p->isSuccessful())->toBeTrue($p->getErrorOutput());

        return trim($p->getOutput());
    }, $processes);
}

function pendingRegistrations(Program $program, Lab $lab, int $count): array
{
    return array_map(fn () => Registration::query()->create([
        'user_id' => User::factory()->create()->id,
        'program_id' => $program->id,
        'lab_id' => $lab->id,
        'status' => Registration::PENDING,
    ])->id, range(1, $count));
}

it('tidak mengonfirmasi dua peserta untuk slot terakhir (AC04)', function () {
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 1, 'status' => 'open']);
    $ids = pendingRegistrations($this->program, $lab, 2);

    $results = confirmConcurrently($ids);

    expect($results)->toEqualCanonicalizing(['confirmed', 'waitlisted'])
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBe(1)
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'waitlisted')->count())->toBe(1)
        ->and(DB::table('passports')->count())->toBe(1);
})->repeat(5);

it('tidak melampaui kapasitas saat banyak konfirmasi serentak', function () {
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'skill', 'title' => 'Skill', 'capacity' => 3, 'status' => 'open']);
    $ids = pendingRegistrations($this->program, $lab, 6);

    $results = confirmConcurrently($ids);

    expect(array_count_values($results))->toEqual(['confirmed' => 3, 'waitlisted' => 3])
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBe(3);
});

/*
| Review QA E04 PENTING-1: urutan lock tunggal lab → registrasi. Sebelumnya skenario
| di bawah menghasilkan Deadlock 1213 (500) — dan cancel waitlisted bisa berujung
| "dipromosikan" padahal minta batal.
*/

/** @param  list<array{0: string, 1: string, 2: float, 3: int}>  $jobs  [action, id, offset, pause_ms] */
function runActions(array $jobs): array
{
    $base = microtime(true) + 1.5;
    $env = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => config('database.connections.mysql.database'),
        'BFF_SERVICE_SECRET' => config('bukajalan.bff_service_secret'),
        'BJ_PORTAL_URL' => config('bukajalan.portal_url'),
        'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
    ];

    $procs = array_map(function (array $job) use ($base, $env) {
        [$action, $id, $offset, $pause] = $job;
        $args = [PHP_BINARY, base_path('tests/Support/run-registration-action.php'), $action, $id, (string) ($base + $offset), (string) $pause];
        if (isset($job[4])) {
            $args[] = $job[4]; // actor id (review/submit)
        }
        $p = new Process($args, base_path(), $env, null, 60);
        $p->start();

        return $p;
    }, $jobs);

    return array_map(function (Process $p) {
        $p->wait();
        expect($p->getExitCode())->toBe(0, $p->getErrorOutput());

        return trim($p->getOutput());
    }, $procs);
}

function seatedRegistration(Program $program, Lab $lab, string $status): string
{
    $reg = Registration::query()->create([
        'user_id' => User::factory()->create()->id, 'program_id' => $program->id, 'lab_id' => $lab->id, 'status' => $status,
    ]);
    if ($status === Registration::WAITLISTED) {
        $reg->forceFill(['waitlisted_at' => now()])->save();
    }
    if ($status === Registration::CONFIRMED) {
        DB::table('passports')->insert(['id' => (string) Str::ulid(), 'registration_id' => $reg->id, 'status' => 'active']);
    }

    return $reg->id;
}

it('membatalkan confirmed dan waitlisted bersamaan tanpa deadlock', function () {
    $this->program->forceFill(['starts_at' => now()->addDays(5)])->save();
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'C', 'capacity' => 1, 'status' => 'open']);
    $a = seatedRegistration($this->program, $lab, Registration::CONFIRMED);
    $b = seatedRegistration($this->program, $lab, Registration::WAITLISTED);

    $out = runActions([['cancel', $b, 0.0, 1000], ['cancel', $a, 0.3, 0]]);

    expect($out)->toBe(['cancelled', 'cancelled'])
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBe(0);
});

it('membatalkan dua confirmed bersamaan dan mempromosikan satu waitlist', function () {
    $this->program->forceFill(['starts_at' => now()->addDays(5)])->save();
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'skill', 'title' => 'S', 'capacity' => 2, 'status' => 'open']);
    $a1 = seatedRegistration($this->program, $lab, Registration::CONFIRMED);
    $a2 = seatedRegistration($this->program, $lab, Registration::CONFIRMED);
    $w = seatedRegistration($this->program, $lab, Registration::WAITLISTED);

    $out = runActions([['cancel', $a1, 0.0, 800], ['cancel', $a2, 0.2, 0]]);

    expect($out)->toBe(['cancelled', 'cancelled'])
        ->and(Registration::query()->find($w)->status)->toBe('confirmed')
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBe(1);
});

it('membatalkan confirmed sambil mengonfirmasi pending tanpa error', function () {
    $this->program->forceFill(['starts_at' => now()->addDays(5)])->save();
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'creator', 'title' => 'K', 'capacity' => 1, 'status' => 'open']);
    $x = seatedRegistration($this->program, $lab, Registration::CONFIRMED);
    $c = seatedRegistration($this->program, $lab, Registration::PENDING);

    $out = runActions([['confirm', $c, 0.0, 800], ['cancel', $x, 0.2, 0]]);

    expect($out[1])->toBe('cancelled')
        ->and($out[0])->toBeIn(['confirmed', 'waitlisted'])
        ->and(Registration::query()->where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBeLessThanOrEqual(1);
});

/*
| Review QA E05/E06 P1: review petugas vs laporan baru peserta. Sebelumnya snapshot
| REPEATABLE READ basi membuat laporan "selesai" lama terverifikasi padahal laporan
| terbaru "sedang berjalan" (gagal 3/3 di MySQL).
*/
it('tidak memverifikasi laporan yang sudah digantikan laporan baru (AC08 race)', function () {
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'C', 'capacity' => 5, 'status' => 'open']);
    $participant = User::factory()->create();
    $reg = Registration::query()->create(['user_id' => $participant->id, 'program_id' => $this->program->id, 'lab_id' => $lab->id, 'status' => 'confirmed']);
    $passportId = (string) Str::ulid();
    DB::table('passports')->insert(['id' => $passportId, 'registration_id' => $reg->id, 'status' => 'active']);
    $officer = User::factory()->create();
    DB::table('role_assignments')->insert(['id' => (string) Str::ulid(), 'user_id' => $officer->id,
        'role' => 'follow_up_officer', 'scope_type' => 'program', 'scope_id' => $this->program->id]);
    $plan = ActionPlan::query()->create([
        'passport_id' => $passportId, 'version' => 1, 'goal' => 'g', 'action' => 'a', 'status' => 'active', 'progress_status' => 'self_reported_done',
    ]);
    $done = ProgressUpdate::query()->create([
        'action_plan_id' => $plan->id, 'reporter_id' => $participant->id, 'reported_status' => 'self_reported_done', 'submitted_at' => now()->subSecond(),
    ]);

    runActions([['review', $done->id, 0.0, 300, $officer->id], ['submit', $plan->id, 0.0, 300, $participant->id]]);

    $latestStatus = ProgressUpdate::query()->where('action_plan_id', $plan->id)
        ->orderByDesc('submitted_at')->orderByDesc('id')->value('reported_status');
    $verified = DB::table('verifications')->where('decision', 'verified')->exists();

    // Invarian: rencana "verified" HANYA bila laporan terbaru memang "selesai".
    expect($plan->fresh()->progress_status === 'verified' ? $latestStatus === 'self_reported_done' : true)->toBeTrue()
        ->and(! $verified || $latestStatus === 'self_reported_done' || $plan->fresh()->progress_status !== 'verified')->toBeTrue();
})->repeat(5);
