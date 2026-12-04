<?php

namespace App\Modules\Registration\Listeners;

use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Registration\Actions\ConfirmRegistration;
use App\Modules\Registration\Models\Registration;
use Throwable;

/**
 * Klik tautan verifikasi PENDAFTARAN → konfirmasi registrasi ITU saja (§8.1).
 *
 * Review privacy E04 B1: login email-link atau reset sandi TIDAK mengonfirmasi apa pun.
 * Kalau tidak begitu, pihak ketiga dapat menanam registrasi + consent di akun orang lain
 * yang baru "tersetujui" saat korban login untuk keperluan lain.
 * Idempoten: registrasi yang bukan pending dilewati oleh ConfirmRegistration.
 */
final class ConfirmPendingRegistrations
{
    public function __construct(private ConfirmRegistration $confirm) {}

    public function handle(EmailVerified $event): void
    {
        if ($event->purpose !== 'verify_email' || $event->subjectId === null) {
            return;
        }

        $id = Registration::query()
            ->whereKey($event->subjectId)
            ->where('user_id', $event->userId)
            ->where('status', Registration::PENDING)
            ->value('id');

        if ($id === null) {
            return;
        }

        try {
            ($this->confirm)($id);
        } catch (Throwable $e) {
            // Jangan gagalkan respons verifikasi (token sudah terpakai): registrasi tetap
            // pending dan peserta dapat mengirim ulang formulir. Kegagalan dilaporkan.
            report($e);
        }
    }
}
