<?php

/**
 * Proses anak untuk test konkurensi (tests/Concurrency).
 * Pemakaian: php run-registration-action.php <confirm|cancel|review|submit> <id> <start_at_unix_float> [pause_ms] [actor_id]
 *   review: id = progress_update_id, actor = petugas; submit: id = action_plan_id, actor = peserta.
 *
 * - Menunggu barrier start_at agar beberapa proses berjalan serentak (gagal bila telat).
 * - pause_ms: jeda SETELAH lock pertama diperoleh — memaksa jendela tumpang-tindih
 *   yang dulu memicu deadlock (review QA E04 PENTING-1).
 * Output: status akhir, atau "ERR:<kode>" bila aksi melempar exception.
 */

use App\Models\User;
use App\Modules\ActionPlan\Actions\ReviewProgress;
use App\Modules\ActionPlan\Actions\SubmitProgress;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\Registration\Actions\CancelRegistration;
use App\Modules\Registration\Actions\ConfirmRegistration;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$_, $action, $registrationId, $startAt] = $argv;
$pauseMs = (int) ($argv[4] ?? 0);
$actorId = $argv[5] ?? null;

if ($pauseMs > 0) {
    $paused = false;
    DB::listen(function ($query) use (&$paused, $pauseMs) {
        if (! $paused && str_contains(strtolower($query->sql), 'for update')) {
            $paused = true;
            usleep($pauseMs * 1000);
        }
    });
}

$wait = (float) $startAt - microtime(true);
if ($wait <= 0) {
    fwrite(STDERR, 'BARRIER_MISSED');
    exit(3);
}
usleep((int) ($wait * 1_000_000));

try {
    echo match ($action) {
        'cancel' => $app->make(CancelRegistration::class)($registrationId)->status,
        'confirm' => $app->make(ConfirmRegistration::class)($registrationId)->status,
        'review' => $app->make(ReviewProgress::class)(User::query()->findOrFail($actorId), $registrationId, 'verified')->decision,
        'submit' => $app->make(SubmitProgress::class)(User::query()->findOrFail($actorId), ActionPlan::query()->findOrFail($registrationId), 'in_progress')->reported_status,
    };
} catch (Throwable $e) {
    echo 'ERR:'.$e->getCode();
}
