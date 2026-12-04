<?php

namespace App\Modules\Notification\Templates;

use App\Models\User;
use App\Modules\Notification\Contracts\OutboxTemplate;
use App\Modules\Notification\Mail\RegistrationStatusMail;
use App\Modules\Registration\Models\Registration;
use Illuminate\Mail\Mailable;
use InvalidArgumentException;

/**
 * Email status registrasi resmi — dikirim SETELAH transaksi berhasil (§8.1).
 * Tidak memuat link Zoom: joining info hanya di portal untuk peserta confirmed
 * setelah dirilis operator (§8.1, AC05).
 */
final class RegistrationStatusTemplate implements OutboxTemplate
{
    private const COPY = [
        'confirmed' => [
            'Pendaftaranmu terkonfirmasi',
            'Selamat! Tempatmu di %s (%s) sudah terkonfirmasi. Digital Passport-mu kini aktif.',
            'Informasi akses Zoom akan tersedia di portal setelah diumumkan penyelenggara.',
        ],
        'promoted' => [
            'Tempatmu kini terkonfirmasi',
            'Kabar baik! Ada tempat yang kosong di %s (%s) dan pendaftaranmu dari daftar tunggu kini terkonfirmasi.',
            'Informasi akses Zoom akan tersedia di portal setelah diumumkan penyelenggara.',
        ],
        'waitlisted' => [
            'Kamu masuk daftar tunggu',
            'Email-mu sudah terverifikasi, tetapi kuota %s (%s) sedang penuh. Kamu masuk daftar tunggu sesuai urutan.',
            'Kami akan mengabari bila ada tempat. Daftar tunggu belum membuka akses paspor dan Zoom.',
        ],
        'cancelled' => [
            'Pendaftaran dibatalkan',
            'Pendaftaranmu di %s (%s) telah dibatalkan.',
            'Jika ini bukan tindakanmu, hubungi kanal bantuan resmi.',
        ],
        'expired' => [
            'Pendaftaran kedaluwarsa',
            'Pendaftaranmu di %s (%s) kedaluwarsa karena email belum diverifikasi.',
            'Kamu dapat mendaftar ulang selama pendaftaran masih dibuka.',
        ],
    ];

    public function __construct(private string $status)
    {
        if (! isset(self::COPY[$status])) {
            throw new InvalidArgumentException('Status email registrasi tidak dikenal.');
        }
    }

    public function build(User $recipient, ?string $subjectId = null): Mailable
    {
        $registration = Registration::query()->with(['program', 'lab'])
            ->where('user_id', $recipient->id) // hanya registrasi milik penerima
            ->findOrFail((string) $subjectId);

        [$subject, $intro, $note] = self::COPY[$this->status];
        $base = rtrim((string) config('bukajalan.portal_url'), '/');

        return (new RegistrationStatusMail(
            subjectLine: $subject,
            greetingName: $recipient->name,
            intro: sprintf($intro, $registration->program->title, $registration->lab->title),
            note: $note,
            actionUrl: $base.'/buka-jalan/'.$registration->program->slug.'/konfirmasi',
        ))->to($recipient->email, $recipient->name);
    }
}
