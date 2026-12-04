<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Contracts\OutboxTemplate;
use App\Modules\Notification\Support\NotificationNoLongerRelevant;
use App\Modules\Notification\Templates\AuthLinkTemplate;
use App\Modules\Notification\Templates\FollowUpReminderTemplate;
use App\Modules\Notification\Templates\RegistrationStatusTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengirim outbox (AC15: kegagalan email dapat di-retry).
 * - Klaim baris secara atomik (lease) agar dua worker tidak mengirim ganda.
 * - Gagal → backoff eksponensial; setelah max_attempts → status failed.
 * - Yang dicatat hanya kode error (nama kelas), bukan pesan/alamat/token.
 */
final class OutboxDispatcher
{
    private const LEASE_MINUTES = 5;

    public function __construct(private TokenService $tokens) {}

    /** @return array{sent: int, failed: int} */
    public function dispatchDue(int $limit = 50): array
    {
        $sent = 0;
        $failed = 0;

        $ids = DB::table('notification_outbox')
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            $row = $this->claim($id);
            if ($row === null) {
                continue; // diambil worker lain
            }

            $recipient = User::query()->find($row->recipient_id);
            if ($recipient === null || ! $recipient->isActive()) {
                // Tidak ada gunanya retry: akun hilang/nonaktif tidak boleh menerima tautan.
                DB::table('notification_outbox')->where('id', $id)->update([
                    'status' => 'failed', 'last_error_code' => 'RECIPIENT_GONE',
                ]);
                $failed++;

                continue;
            }

            try {
                Mail::send($this->template($row->template)->build($recipient, $row->subject_id));

                DB::table('notification_outbox')->where('id', $id)->update([
                    'status' => 'sent', 'sent_at' => now(), 'last_error_code' => null,
                ]);
                $sent++;
            } catch (NotificationNoLongerRelevant) {
                DB::table('notification_outbox')->where('id', $id)->update([
                    'status' => 'failed', 'last_error_code' => 'NO_LONGER_RELEVANT',
                ]);
                $failed++;
            } catch (Throwable $e) {
                $this->markFailure($row, $e);
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function claim(string $id): ?object
    {
        $affected = DB::table('notification_outbox')
            ->where('id', $id)
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => now()->addMinutes(self::LEASE_MINUTES),
            ]);

        return $affected === 1 ? DB::table('notification_outbox')->where('id', $id)->first() : null;
    }

    private function markFailure(object $row, Throwable $e): void
    {
        $max = (int) config('bukajalan.outbox.max_attempts', 5);
        $code = substr(class_basename($e), 0, 60);
        $giveUp = $row->attempts >= $max;

        DB::table('notification_outbox')->where('id', $row->id)->update([
            'status' => $giveUp ? 'failed' : 'pending',
            'next_attempt_at' => now()->addMinutes(2 ** min($row->attempts, 6)),
            'last_error_code' => $code,
        ]);

        Log::warning('outbox.send_failed', [
            'outbox_id' => $row->id, 'template' => $row->template, 'attempts' => $row->attempts,
            'error' => $code, 'gave_up' => $giveUp,
        ]);
    }

    private function template(string $name): OutboxTemplate
    {
        return match ($name) {
            'auth.login_link' => AuthLinkTemplate::loginLink($this->tokens),
            'auth.verify_email' => AuthLinkTemplate::verifyEmail($this->tokens),
            'auth.password_reset' => AuthLinkTemplate::passwordReset($this->tokens),
            'staff.invite' => AuthLinkTemplate::staffInvite($this->tokens),
            'registration.confirmed', 'registration.waitlisted', 'registration.promoted',
            'registration.cancelled' => new RegistrationStatusTemplate(substr($name, strlen('registration.'))),
            'followup.reminder' => app(FollowUpReminderTemplate::class),
            default => throw new \InvalidArgumentException('Template outbox tidak dikenal.'),
        };
    }

    /** Kirim ulang baris yang gagal permanen (aksi operator, AC15). */
    public function retryFailed(string $id): bool
    {
        return DB::table('notification_outbox')
            ->where('id', $id)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()]) === 1;
    }
}
