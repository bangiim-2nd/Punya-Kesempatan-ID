<?php

namespace App\Modules\Notification\Templates;

use App\Models\User;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Contracts\OutboxTemplate;
use App\Modules\Notification\Mail\AuthLinkMail;
use Illuminate\Mail\Mailable;

/**
 * Template bertautan token. Token diterbitkan DI SINI (saat kirim), bukan saat
 * request, sehingga plaintext hanya hidup di memori proses pengirim.
 * Tautan GET membuka halaman konfirmasi; token dikonsumsi via POST (§16).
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
    ) {}

    public static function loginLink(TokenService $tokens): self
    {
        return new self($tokens, 'login', '/verifikasi-email',
            'Tautan masuk Buka Jalan',
            'Gunakan tombol di bawah untuk masuk ke akun Buka Jalan-mu.',
            'Masuk ke Buka Jalan');
    }

    public static function verifyEmail(TokenService $tokens): self
    {
        return new self($tokens, 'verify_email', '/verifikasi-email',
            'Verifikasi email pendaftaran',
            'Konfirmasikan alamat email ini untuk melanjutkan pendaftaranmu di Buka Jalan.',
            'Verifikasi email');
    }

    public static function passwordReset(TokenService $tokens): self
    {
        return new self($tokens, 'password_reset', '/masuk/atur-sandi',
            'Atur kata sandi Buka Jalan',
            'Gunakan tombol di bawah untuk membuat atau mengganti kata sandi akunmu.',
            'Atur kata sandi');
    }

    public function build(User $recipient, ?string $subjectId = null): Mailable
    {
        $token = $this->tokens->issue($recipient, $this->purpose);
        $base = rtrim((string) config('bukajalan.portal_url'), '/');

        return (new AuthLinkMail(
            subjectLine: $this->subject,
            greetingName: $recipient->name,
            intro: $this->intro,
            actionLabel: $this->actionLabel,
            // Token di FRAGMENT (#t=), bukan query: fragment tidak pernah dikirim ke
            // server, jadi tidak tercatat di access log proxy/CDN (review privacy E03 B2).
            actionUrl: $base.$this->path.'#t='.$token,
            ttlMinutes: (int) config('bukajalan.email_verification.ttl_minutes', 30),
        ))->to($recipient->email, $recipient->name);
    }
}
