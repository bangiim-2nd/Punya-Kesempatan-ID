<?php

namespace App\Modules\Registration\Listeners;

use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Registration\Actions\ConfirmRegistration;
use App\Modules\Registration\Models\Registration;

/**
 * EmailVerified → konfirmasi registrasi pending pengguna (§8.1).
 * Idempoten: event juga muncul pada setiap login email-link; registrasi yang
 * bukan pending dilewati oleh ConfirmRegistration.
 */
final class ConfirmPendingRegistrations
{
    public function __construct(private ConfirmRegistration $confirm) {}

    public function handle(EmailVerified $event): void
    {
        Registration::query()
            ->where('user_id', $event->userId)
            ->where('status', Registration::PENDING)
            ->pluck('id')
            ->each(fn (string $id) => ($this->confirm)($id));
    }
}
