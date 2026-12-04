<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Antrekan notifikasi ke `notification_outbox` (Blueprint §5, AC15).
 * Baris outbox TIDAK membawa payload pribadi — hanya penerima, template, dan
 * event_key unik (idempoten). Isi email (termasuk token) disusun saat dikirim.
 */
final class OutboxWriter
{
    /** @return bool false bila event_key sudah ada (idempoten) */
    public function enqueue(User $recipient, string $template, string $eventKey, ?string $subjectId = null): bool
    {
        try {
            DB::table('notification_outbox')->insert([
                'id' => (string) Str::ulid(),
                'event_key' => $eventKey,
                'recipient_id' => $recipient->id,
                'channel' => 'email',
                'template' => $template,
                'subject_id' => $subjectId,
                'status' => 'pending',
                'attempts' => 0,
                'next_attempt_at' => now(),
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
