<?php

use App\Modules\Notification\Services\OutboxDispatcher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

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
    $this->info("Prune: {$tokens} token, {$sessions} sesi.");
})->purpose('Hapus token verifikasi dan sesi peserta yang kedaluwarsa');

Schedule::command('outbox:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('identity:prune')->dailyAt('03:00')->timezone('Asia/Jakarta');
Schedule::command('queue:prune-failed --hours=168')->daily();
