<?php

namespace App\Modules\Notification\Templates;

use App\Models\User;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Support\UnsubscribeToken;
use App\Modules\Notification\Contracts\OutboxTemplate;
use App\Modules\Notification\Mail\RegistrationStatusMail;
use App\Modules\Notification\Support\NotificationNoLongerRelevant;
use Illuminate\Mail\Mailable;

/**
 * Pengingat checkpoint D+7/30/90 (AC11). Diperiksa ULANG saat kirim: bila consent
 * follow_up sudah dicabut atau checkpoint tidak lagi `scheduled`, email dibatalkan.
 * Isi email tidak memuat rencana/data pribadi — hanya ajakan membuka portal.
 */
final class FollowUpReminderTemplate implements OutboxTemplate
{
    public function __construct(private ConsentService $consents) {}

    public function build(User $recipient, ?string $subjectId = null): Mailable
    {
        $followUp = FollowUp::query()->whereKey((string) $subjectId)
            ->whereHas('passport', fn ($q) => $q->where('status', 'active')
                ->whereHas('registration', fn ($r) => $r->where('status', 'confirmed')->where('user_id', $recipient->id)))
            ->first();

        // Cek ulang saat kirim: checkpoint aktif, paspor aktif/registrasi confirmed, consent aktif.
        if ($followUp === null || $followUp->status !== 'scheduled' || ! $this->consents->hasActive($recipient, 'follow_up')) {
            throw new NotificationNoLongerRelevant('Pengingat tidak lagi relevan.');
        }

        $base = rtrim((string) config('bukajalan.portal_url'), '/');
        $consentId = (string) Consent::query()->where('user_id', $recipient->id)->where('purpose', 'follow_up')
            ->whereNull('withdrawn_at')->orderByDesc('granted_at')->value('id');
        $token = rawurlencode(UnsubscribeToken::make($consentId));

        return (new RegistrationStatusMail(
            subjectLine: "Cek langkahmu: D+{$followUp->checkpoint_days}",
            greetingName: $recipient->name,
            intro: "Sudah {$followUp->checkpoint_days} hari sejak Online Lab. Bagaimana kemajuan rencana My Next Step-mu? Ceritakan singkat di portal — cukup satu klik.",
            note: 'Tindak lanjut ini sukarela. Kamu bisa berhenti menerima pengingat kapan saja lewat tautan di bawah email ini.',
            actionUrl: $base.'/buka-jalan/paspor/tindak-lanjut',
            actionLabel: 'Perbarui kemajuan',
            // Halaman manusia: token di FRAGMENT (tidak masuk log server). One-click: URL lengkap (RFC 8058).
            unsubscribeUrl: $base.'/berhenti-pengingat#t='.$token,
            oneClickUnsubscribeUrl: $base.'/api/unsubscribe?t='.$token,
        ))->to($recipient->email, $recipient->name);
    }
}
