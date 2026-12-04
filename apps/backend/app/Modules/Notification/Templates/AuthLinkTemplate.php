<?php

namespace App\Modules\Notification\Templates;

use App\Models\User;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Contracts\OutboxTemplate;
use App\Modules\Notification\Mail\AuthLinkMail;
use App\Modules\Notification\Support\NotificationNoLongerRelevant;
use App\Modules\Registration\Models\Registration;
use Illuminate\Mail\Mailable;

/**
 * Template bertautan token. Token diterbitkan DI SINI (saat kirim), bukan saat
 * request, sehingga plaintext hanya hidup di memori proses pengirim.
 * Tautan GET membuka halaman konfirmasi; token dikonsumsi via POST (§16).
 *
 * Review privacy E04:
 * - B1: token verify_email diikat ke registrasi (subject) dan email menyebut program,
 *   lab, dan pilihan tindak lanjut yang akan disetujui dengan mengklik tautan.
 * - P1: akun yang belum terverifikasi disapa generik — nama dari formulir anonim tidak
 *   pernah dikirim ke alamat pihak ketiga.
 */
final class AuthLinkTemplate implements OutboxTemplate
{
    public function __construct(
        private TokenService $tokens,
        private string $purpose,
        private string $path,
        private string $subject,
        private string $intro,
        private string $actionLabel,
        private string $ignoreNote,
        private ?string $baseUrl = null, // default portal peserta; undangan staf → Admin Center
    ) {}

    public static function loginLink(TokenService $tokens): self
    {
        return new self($tokens, 'login', '/verifikasi-email',
            'Tautan masuk Buka Jalan',
            'Gunakan tombol di bawah untuk masuk ke akun Buka Jalan-mu.',
            'Masuk ke Buka Jalan',
            'Jika kamu tidak meminta email ini, abaikan saja — tanpa tautan ini tidak ada yang bisa masuk ke akunmu.');
    }

    public static function verifyEmail(TokenService $tokens): self
    {
        return new self($tokens, 'verify_email', '/verifikasi-email',
            'Konfirmasi pendaftaran Buka Jalan',
            'Seseorang mendaftarkan alamat email ini di Buka Jalan. Tekan tombol di bawah HANYA jika itu kamu dan rincian berikut benar:',
            'Ya, konfirmasi pendaftaran saya',
            'Jika bukan kamu, abaikan email ini — pendaftaran tidak akan diproses dan akan kedaluwarsa dengan sendirinya.');
    }

    public static function passwordReset(TokenService $tokens): self
    {
        return new self($tokens, 'password_reset', '/masuk/atur-sandi',
            'Atur kata sandi Buka Jalan',
            'Gunakan tombol di bawah untuk membuat atau mengganti kata sandi akunmu.',
            'Atur kata sandi',
            'Jika kamu tidak meminta email ini, abaikan saja — kata sandimu tidak berubah.');
    }

    /** Undangan staf: atur sandi Admin Center (MFA wajib setelahnya). */
    public static function staffInvite(TokenService $tokens): self
    {
        return new self($tokens, 'password_reset', '/admin/atur-sandi',
            'Undangan Admin Center Buka Jalan',
            'Kamu ditambahkan sebagai staf Admin Center Buka Jalan. Atur kata sandi, lalu aktifkan verifikasi dua langkah (aplikasi authenticator) saat pertama masuk.',
            'Atur kata sandi staf',
            'Jika kamu tidak mengharapkan undangan ini, abaikan email ini dan hubungi penyelenggara.',
            rtrim((string) config('app.url'), '/'));
    }

    public function build(User $recipient, ?string $subjectId = null): Mailable
    {
        $details = [];

        if ($this->purpose === 'verify_email') {
            $registration = $subjectId === null ? null : Registration::query()
                ->with(['program:id,title', 'lab:id,title'])
                ->where('user_id', $recipient->id)
                ->whereKey($subjectId)
                ->first();

            if ($registration === null || $registration->status !== Registration::PENDING) {
                throw new NotificationNoLongerRelevant('Registrasi tidak lagi menunggu verifikasi.');
            }

            $details = [
                'Program: '.$registration->program->title,
                'Lab: '.$registration->lab->title,
                'Tindak lanjut D+7/30/90: '.($registration->follow_up_opt_in ? 'bersedia dihubungi' : 'tidak'),
                'Pernyataan usia: 18 tahun atau lebih',
            ];
        }

        $token = $this->tokens->issue($recipient, $this->purpose, $this->purpose === 'verify_email' ? $subjectId : null);
        $base = $this->baseUrl ?? rtrim((string) config('bukajalan.portal_url'), '/');

        return (new AuthLinkMail(
            subjectLine: $this->subject,
            greetingName: $recipient->email_verified_at !== null ? $recipient->name : null,
            intro: $this->intro,
            details: $details,
            actionLabel: $this->actionLabel,
            // Token di FRAGMENT (#t=), bukan query: fragment tidak pernah dikirim ke
            // server, jadi tidak tercatat di access log proxy/CDN (review privacy E03 B2).
            actionUrl: $base.$this->path.'#t='.$token,
            ttlMinutes: (int) config('bukajalan.email_verification.ttl_minutes', 30),
            ignoreNote: $this->ignoreNote,
        ))->to($recipient->email);
    }
}
