<?php

namespace App\Modules\Notification\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email bertautan sekali pakai. Dikirim sinkron oleh worker outbox (bukan di-queue
 * lagi) sehingga URL bertoken tidak pernah diserialisasi ke tabel jobs.
 */
class AuthLinkMail extends Mailable
{
    use Queueable;

    /** @param  list<string>  $details  rincian yang disetujui dengan mengklik tautan */
    public function __construct(
        public string $subjectLine,
        public ?string $greetingName,
        public string $intro,
        public array $details,
        public string $actionLabel,
        public string $actionUrl,
        public int $ttlMinutes,
        public string $ignoreNote,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.auth-link', text: 'mail.auth-link-text');
    }
}
