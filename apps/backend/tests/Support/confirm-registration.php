<?php

/**
 * Proses anak untuk test konkurensi AC04 (tests/Concurrency).
 * Pemakaian: php confirm-registration.php <registration_id> <start_at_unix_float>
 * Menunggu sampai start_at (barrier) agar beberapa proses berjalan serentak.
 */

use App\Modules\Registration\Actions\ConfirmRegistration;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$_, $registrationId, $startAt] = $argv;

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

$registration = $app->make(ConfirmRegistration::class)($registrationId);

echo $registration->status;
