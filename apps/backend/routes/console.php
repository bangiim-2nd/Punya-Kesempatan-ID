<?php

use App\Models\User;
use App\Modules\Admin\Actions\AssignStaffRole;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\FollowUp\Actions\ScheduleFollowUps;
use App\Modules\FollowUp\Actions\SendFollowUpReminders;
use App\Modules\Identity\Actions\AnonymizeUser;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Models\StaffMfa;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Notification\Services\OutboxDispatcher;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Actions\ExpirePendingRegistrations;
use App\Modules\Registration\Models\Registration;
use App\Support\Backup\BackupService;
use App\Support\Privacy\PrivacyLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

/*
| Scheduler wajib berjalan tiap menit di server (Blueprint §17):
|   * * * * * php artisan schedule:run
| Lokal: `php artisan schedule:work` atau jalankan `php artisan outbox:dispatch` manual.
*/

Artisan::command('outbox:dispatch {--limit=50}', function (OutboxDispatcher $dispatcher) {
    $result = $dispatcher->dispatchDue((int) $this->option('limit'));
    $this->info("Outbox: {$result['sent']} terkirim, {$result['failed']} gagal.");
})->purpose('Kirim notifikasi email yang tertunda dari notification_outbox');

Artisan::command('identity:prune', function () {
    // Token & sesi kedaluwarsa tidak disimpan lebih lama dari perlu (§16, review privacy).
    $tokens = DB::table('email_verification_tokens')->where('expires_at', '<', now()->subDay())->delete();
    $sessions = DB::table('participant_sessions')
        ->where(fn ($q) => $q->where('expires_at', '<', now())->orWhereNotNull('revoked_at'))
        ->where('last_seen_at', '<', now()->subDays(7))
        ->delete();
    $idem = DB::table('idempotency_keys')->where('expires_at', '<', now())->delete();
    $this->info("Prune: {$tokens} token, {$sessions} sesi, {$idem} idempotency key.");
})->purpose('Hapus token verifikasi dan sesi peserta yang kedaluwarsa');

Artisan::command('registrations:expire', function (ExpirePendingRegistrations $expire) {
    $this->info('Registrasi pending kedaluwarsa: '.$expire().'.');
})->purpose('Tandai registrasi pending yang tidak diverifikasi sebagai expired');

Artisan::command('followups:schedule', function (ScheduleFollowUps $schedule) {
    $this->info('Checkpoint tindak lanjut dibuat/diselaraskan: '.$schedule().'.');
})->purpose('Jadwalkan checkpoint D+7/30/90 dari tanggal kegiatan (WIB)');

Artisan::command('followups:remind', function (SendFollowUpReminders $remind) {
    $this->info('Pengingat tindak lanjut diantrekan: '.$remind().'.');
})->purpose('Antrekan pengingat checkpoint yang jatuh tempo (hanya consent follow_up aktif)');

/*
| Undang staf Admin Center. Role ter-scope dicek CHECK constraint (matriks ADR-009).
| Perubahan role berikutnya lewat Admin "Access & Privacy" (diaudit).
*/
Artisan::command('staff:invite {email} {name} {role} {scope_type=global} {scope_id?}', function (string $email, string $name, string $role, string $scope_type, ?string $scope_id = null) {
    try {
        $result = app(AssignStaffRole::class)(null, $email, $name, $role, $scope_type, $scope_id);
    } catch (ValidationException $e) {
        $this->error(collect($e->errors())->flatten()->first() ?? 'Kombinasi role/scope tidak sah (lihat ADR-009).');

        return 1;
    }

    $this->info($result['invited']
        ? "Undangan staf diantrekan ({$role}/{$scope_type}). Jalankan outbox:dispatch untuk mengirim."
        : "Role {$role}/{$scope_type} diberikan ke staf yang sudah bersandi (tanpa undangan baru).");

    return 0;
})->purpose('Undang staf Admin Center dengan role ter-scope');

Schedule::command('followups:schedule')->hourly()->withoutOverlapping();
Schedule::command('followups:remind')->hourlyAt(5)->withoutOverlapping();
Schedule::command('registrations:expire')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('outbox:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('backup:verify')->weeklyOn(0, '04:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('identity:prune')->dailyAt('03:00')->timezone('Asia/Jakarta');
Schedule::command('queue:prune-failed --hours=168')->daily();

/*
| UAT local/staging: buka/tutup jendela pendaftaran program demo & atur kapasitas lab.
| Ditolak di production — di production perubahan ini lewat Admin Center (E07, diaudit).
*/
Artisan::command('demo:registration {slug} {action : open|close} {--capacity= : kapasitas tiap lab}', function (string $slug, string $action) {
    if (app()->isProduction()) {
        $this->error('Perintah ini tidak tersedia di production.');

        return 1;
    }

    if (! in_array($action, ['open', 'close'], true)) {
        $this->error('Aksi harus "open" atau "close".');

        return 1;
    }

    // Hanya program berlabel demo — program resmi dibuka lewat Admin yang diaudit (E07).
    $program = DB::table('programs')->where('slug', $slug)->where('is_demo', true)->first();
    if ($program === null) {
        $this->error("Program demo {$slug} tidak ditemukan.");

        return 1;
    }

    DB::table('programs')->where('id', $program->id)->update($action === 'open'
        ? ['registration_opens_at' => now()->subMinute(), 'registration_closes_at' => now()->addDays(14)]
        : ['registration_closes_at' => now()->subMinute()]);

    if ($this->option('capacity') !== null) {
        DB::table('labs')->where('program_id', $program->id)->update(['capacity' => max(0, (int) $this->option('capacity'))]);
    }

    $this->info("Pendaftaran {$slug}: {$action}".($this->option('capacity') !== null ? ', kapasitas lab = '.$this->option('capacity') : '').'.');

    return 0;
})->purpose('UAT: buka/tutup pendaftaran program demo (bukan production)');

/*
| E2E lokal (E08-b): siapkan program demo 00 terbuka + 3 staf uji ber-MFA dengan kredensial
| yang diketahui suite Playwright. DITOLAK di luar local/testing — tidak pernah ada di staging/
| production. Akun hanya domain example.test (fiktif, §21).
*/
Artisan::command('e2e:prepare {--password=E2eStafUji2026x} {--totp-secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP}', function () {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('e2e:prepare hanya untuk local/testing.');

        return 1;
    }

    $program = Program::query()->where('slug', '00')->where('is_demo', true)->first();
    if ($program === null) {
        $this->error('Program demo 00 tidak ditemukan (jalankan migrate --seed).');

        return 1;
    }

    $program->forceFill(['status' => 'published', 'registration_opens_at' => now()->subMinute(), 'registration_closes_at' => now()->addDays(14)])->save();
    Lab::query()->where('program_id', $program->id)->update(['status' => 'open', 'capacity' => DB::raw('GREATEST(capacity, 500)')]);
    $career = Lab::query()->where('program_id', $program->id)->where('code', 'career')->firstOrFail();

    $staff = [
        'e2e.fasilitator@example.test' => ['E2E Fasilitator', 'facilitator', 'lab', $career->id],
        'e2e.petugas@example.test' => ['E2E Petugas', 'follow_up_officer', 'program', $program->id],
        'e2e.pm@example.test' => ['E2E Program Manager', 'program_manager', 'program', $program->id],
    ];
    foreach ($staff as $email => [$name, $role, $scopeType, $scopeId]) {
        $user = User::query()->where('normalized_email', User::normalizeEmail($email))->first() ?? new User(['name' => $name, 'email' => $email]);
        $user->forceFill(['status' => 'active', 'password' => $this->option('password'), 'email_verified_at' => now()])->save();
        RoleAssignment::query()->firstOrCreate(['user_id' => $user->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
        StaffMfa::query()->updateOrCreate(['user_id' => $user->id], ['secret' => $this->option('totp-secret')])
            ->forceFill(['confirmed_at' => now(), 'last_used_step' => null])->save();
        RateLimiter::clear('admin-mfa:'.$user->id);
        RateLimiter::clear('admin-mfa-day:'.$user->id);
    }

    $this->info('E2E siap: program 00 terbuka, staf: '.implode(', ', array_keys($staff)));

    return 0;
})->purpose('E2E lokal: buka program demo 00 + staf uji ber-MFA (local/testing saja)');

/*
| Backup & restore (E08-c, ADR-018, runbook docs/runbooks/backup-restore.md).
*/
Artisan::command('backup:key', function () {
    $this->line('BJ_BACKUP_KEY='.BackupService::generateKey());
    $this->warn('Simpan kunci ini di .env DAN di pengelola rahasia di luar server. Tanpa kunci, backup tidak dapat dipulihkan.');
})->purpose('Buat kunci enkripsi backup baru (base64 32 byte)');

Artisan::command('backup:run', function (BackupService $backups) {
    $result = $backups->create();
    $pruned = $backups->prune();
    $this->info("Backup: {$result['manifest']['file']} ({$result['manifest']['bytes']} byte, sha256 {$result['manifest']['sha256']}). Dihapus (retensi): {$pruned}.");
})->purpose('Backup database terenkripsi (harian) + hapus backup melewati retensi');

Artisan::command('backup:verify', function (BackupService $backups) {
    $result = $backups->verify();
    if (! $result['ok']) {
        $this->error('Uji restore GAGAL: jumlah baris berbeda pada '.implode(', ', array_keys($result['mismatches'])).'.');

        return 1;
    }
    $this->info("Uji restore OK: {$result['backup']} dipulihkan & dicocokkan dalam {$result['seconds']} detik (target RTO 4 jam).");

    return 0;
})->purpose('Uji restore: backup → database sementara → cocokkan jumlah baris → hapus');

Artisan::command('backup:restore {file} {--database= : database target (default: <db>_restore)} {--into-primary : pulihkan ke database utama} {--force}', function (BackupService $backups, string $file) {
    $primary = config('database.connections.'.config('database.default').'.database');
    $path = is_file($file) ? $file : rtrim((string) config('bukajalan.backup.path'), '/\\').DIRECTORY_SEPARATOR.basename($file);
    if (! is_file($path)) {
        $this->error('Berkas backup tidak ditemukan.');

        return 1;
    }

    $target = $this->option('into-primary') ? $primary : ($this->option('database') ?: substr($primary, 0, 50).'_restore');
    try {
        BackupService::assertDatabaseName($target); // validasi SEBELUM perintah DDL apa pun
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    // Bandingkan tanpa peka huruf (MySQL Windows/macOS: lower_case_table_names ≠ 0) — E08 M4.
    $isPrimary = strcasecmp($target, $primary) === 0;
    if ($isPrimary && ! ($this->option('into-primary') && $this->option('force'))) {
        $this->error('Memulihkan ke database utama butuh --into-primary --force (aktifkan maintenance mode dulu; lihat runbook).');

        return 1;
    }

    if (! $isPrimary) {
        $tables = (int) DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$target])->n;
        if ($tables > 0 && ! $this->option('force')) {
            $this->error("Database `{$target}` sudah berisi tabel. Pilih nama lain atau tambahkan --force bila memang ingin menimpanya.");

            return 1;
        }
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$target}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    }
    $backups->restore($path, $target);
    $this->info("Dipulihkan ke database `{$target}`.");

    return 0;
})->purpose('Pulihkan backup terenkripsi (default ke database terpisah, bukan utama)');

/*
| Load test (E08-d, docs/runbooks/load-test.md): peserta fiktif loadtest.N@example.test dengan
| registrasi terkonfirmasi + paspor + sesi BFF. Hanya local/staging. Token sesi = rahasia →
| berkas privat 0600; cabut dengan --revoke setelah pengujian.
*/
Artisan::command('loadtest:prepare {count=100} {--output=} {--revoke}', function (SessionManager $sessions) {
    if (! app()->environment(['local', 'staging', 'testing'])) {
        $this->error('loadtest:prepare tidak tersedia di production.');

        return 1;
    }

    $users = User::query()->where('email', 'like', 'loadtest.%@example.test');
    if ($this->option('revoke')) {
        $n = DB::table('participant_sessions')->whereIn('user_id', $users->pluck('id'))->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->info("Sesi load test dicabut: {$n}.");

        return 0;
    }

    // Hanya program BERLABEL DEMO — tidak pernah menyuntik registrasi ke program resmi (E08 m8).
    $program = Program::query()->where('slug', '00')->where('is_demo', true)->first();
    if ($program === null) {
        $this->error('Program demo 00 tidak ditemukan (loadtest hanya untuk program berlabel demo).');

        return 1;
    }
    $lab = Lab::query()->where('program_id', $program->id)->orderBy('sort_order')->firstOrFail();
    $output = $this->option('output') ?: storage_path('app/private/loadtest-sessions.csv');
    $rows = ['token,passport_id'];

    foreach (range(1, max(1, (int) $this->argument('count'))) as $i) {
        $email = "loadtest.{$i}@example.test";
        $user = User::query()->where('normalized_email', User::normalizeEmail($email))->first() ?? new User(['name' => "Load Test {$i}", 'email' => $email]);
        $user->forceFill(['status' => 'active', 'email_verified_at' => now()])->save();
        $reg = Registration::query()->firstOrCreate(
            ['user_id' => $user->id, 'program_id' => $program->id],
            ['lab_id' => $lab->id, 'status' => Registration::CONFIRMED],
        );
        if ($reg->status !== Registration::CONFIRMED) {
            $reg->forceFill(['status' => Registration::CONFIRMED, 'confirmed_at' => now()])->save();
        }
        $passport = Passport::query()->firstOrCreate(['registration_id' => $reg->id], ['status' => 'active']);
        $rows[] = $sessions->start($user)['token'].','.$passport->id;
    }

    File::ensureDirectoryExists(dirname($output), 0700);
    $old = umask(0077); // token sesi = rahasia: tidak ada jendela waktu dengan izin longgar
    try {
        File::put($output, implode("\n", $rows)."\n");
    } finally {
        umask($old);
    }
    $this->info('Sesi load test: '.(count($rows) - 1)." → {$output} (rahasia; hapus setelah uji & jalankan --revoke).");

    return 0;
})->purpose('Load test: siapkan peserta fiktif + sesi BFF (local/staging saja)');

/*
| Setelah memulihkan DB dari backup (runbook backup-restore §4): terapkan ulang anonimisasi &
| penarikan consent yang terjadi SETELAH backup dibuat, dari ledger di luar DB (ADR-019).
*/
Artisan::command('privacy:reapply', function (AnonymizeUser $anonymize) {
    $anonymized = 0;
    $withdrawn = 0;
    foreach (PrivacyLedger::entries() as $entry) {
        $user = User::query()->find($entry['user_id']);
        if ($user === null) {
            continue;
        }
        if ($entry['type'] === 'anonymized' && $user->status !== 'deleted') {
            $anonymize(null, $user);
            $anonymized++;
        }
        if ($entry['type'] === 'consent_withdrawn' && isset($entry['purpose'])) {
            // Hanya consent yang diberikan SEBELUM penarikan tercatat (opt-in ulang sesudahnya dihormati).
            $withdrawn += DB::table('consents')->where('user_id', $user->id)->where('purpose', $entry['purpose'])
                ->whereNull('withdrawn_at')->where('granted_at', '<=', CarbonImmutable::parse($entry['at']))
                ->update(['withdrawn_at' => now()]);
        }
    }
    $this->info("Diterapkan ulang dari ledger: {$anonymized} anonimisasi, {$withdrawn} consent ditarik.");
})->purpose('Terapkan ulang anonimisasi & penarikan consent dari ledger setelah restore backup');
