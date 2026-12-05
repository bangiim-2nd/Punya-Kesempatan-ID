<?php

namespace App\Modules\Notification\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** Email status registrasi (tanpa token, tanpa link Zoom). Dikirim sinkron oleh worker outbox. */
class RegistrationStatusMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $greetingName,
        public string $intro,
        public string $note,
        public string $actionUrl,
        public string $actionLabel = 'Lihat status pendaftaran',
        /** Tautan halaman berhenti (manusia) + URL one-click RFC 8058 (klien email). */
        public ?string $unsubscribeUrl = null,
        public ?string $oneClickUnsubscribeUrl = null,
    ) {}

    public function headers(): Headers
    {
        if ($this->oneClickUnsubscribeUrl === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->oneClickUnsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.registration-status', text: 'mail.registration-status-text');
    }
}
