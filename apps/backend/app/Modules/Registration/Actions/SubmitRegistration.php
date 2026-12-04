<?php

namespace App\Modules\Registration\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Support\EmailSendThrottle;
use App\Modules\Notification\Services\OutboxWriter;
use App\Modules\Registration\Models\Registration;
use App\Support\Http\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pendaftaran publik (Blueprint §8.1, AC02, AC03).
 *
 * Aturan:
 * - Program harus published & pendaftaran dibuka; lab harus milik program & tidak closed.
 * - Respons ke klien SELALU generik (202) — tidak membedakan akun baru/lama atau
 *   registrasi yang sudah ada.
 * - Akun lama tidak diambil alih: nama/email user yang sudah ada TIDAK diubah,
 *   dan consent baru dicatat setelah email terbukti (ConfirmRegistration).
 * - Pending tidak memesan kuota. Satu registrasi per user/program (retry tidak menggandakan).
 */
final class SubmitRegistration
{
    public function __construct(private OutboxWriter $outbox) {}

    /**
     * @param  array{name: string, email: string, lab_code: string, privacy_notice_version: string, follow_up_opt_in?: bool}  $input
     */
    public function __invoke(string $programSlug, array $input, string $clientIp): void
    {
        $program = Program::query()->publiclyVisible()->where('slug', $programSlug)->firstOrFail();

        if ($program->registrationState() !== 'open') {
            throw ApiException::registrationClosed();
        }

        $lab = Lab::query()
            ->where('program_id', $program->id)
            ->where('code', $input['lab_code'])
            ->whereIn('status', ['open', 'full']) // full → tetap diterima, berujung waitlist
            ->first();

        if ($lab === null) {
            throw ApiException::invalidLab();
        }

        $normalized = User::normalizeEmail($input['email']);

        $registration = DB::transaction(function () use ($program, $lab, $input, $normalized) {
            $user = $this->findOrCreateUser($input['name'], $input['email'], $normalized);
            if (! $user->isActive()) {
                return null;
            }

            $existing = Registration::query()
                ->where('user_id', $user->id)
                ->where('program_id', $program->id)
                ->lockForUpdate()
                ->first();

            $intent = [
                'lab_id' => $lab->id,
                'consent_policy_version' => $input['privacy_notice_version'],
                'follow_up_opt_in' => (bool) ($input['follow_up_opt_in'] ?? false),
                'age_attested_at' => now(),
            ];

            if ($existing?->status === Registration::EXPIRED) {
                // Pending yang kedaluwarsa tidak pernah memesan kuota/paspor → boleh daftar ulang.
                $existing->delete();
                $existing = null;
            }

            if ($existing === null) {
                try {
                    return DB::transaction(fn () => Registration::query()->create($intent + [
                        'user_id' => $user->id,
                        'program_id' => $program->id,
                        'status' => Registration::PENDING,
                    ]));
                } catch (UniqueConstraintViolationException) {
                    // Kiriman kembar bersamaan: yang lain sudah membuat baris → tidak ada perubahan.
                    return null;
                }
            }

            if ($existing->status === Registration::PENDING) {
                // Kiriman terakhir sebelum verifikasi berlaku (mis. ganti pilihan lab).
                $existing->forceFill($intent)->save();

                return $existing;
            }

            return null; // confirmed / waitlisted / cancelled: tidak ada perubahan, respons tetap generik
        });

        if ($registration === null) {
            return;
        }

        if (EmailSendThrottle::allow('reg-verify', $normalized, $clientIp)) {
            $this->outbox->enqueue(
                $registration->user()->firstOrFail(),
                'auth.verify_email',
                'reg.verify:'.$registration->id.':'.Str::ulid(),
                $registration->id,
            );
        }
    }

    private function findOrCreateUser(string $name, string $email, string $normalized): User
    {
        $user = User::query()->where('normalized_email', $normalized)->lockForUpdate()->first();
        if ($user !== null) {
            return $user;
        }

        try {
            return DB::transaction(function () use ($name, $email) {
                $user = new User(['name' => trim($name), 'email' => trim($email)]);
                // Set eksplisit: default kolom DB tidak terbaca model yang baru dibuat.
                $user->forceFill(['status' => 'active'])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan untuk email baru: pakai akun yang menang.
            return User::query()->where('normalized_email', $normalized)->firstOrFail();
        }
    }
}
