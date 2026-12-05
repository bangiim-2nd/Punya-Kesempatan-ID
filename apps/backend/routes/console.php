<?php

use App\Models\User;
use App\Modules\Admin\Actions\AssignStaffRole;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\FollowUp\Actions\ScheduleFollowUps;
use App\Modules\FollowUp\Actions\SendFollowUpReminders;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Models\StaffMfa;
use App\Modules\Notification\Services\OutboxDispatcher;
use App\Modules\Registration\Actions\ExpirePendingRegistrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
