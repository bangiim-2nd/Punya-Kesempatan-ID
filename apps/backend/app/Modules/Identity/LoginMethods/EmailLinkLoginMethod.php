<?php

namespace App\Modules\Identity\LoginMethods;

use App\Models\User;
use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Support\ClientIp;
use App\Modules\Identity\Support\EmailSendThrottle;
use App\Modules\Identity\Support\LoginResult;
use App\Modules\Notification\Services\OutboxWriter;
use Illuminate\Support\Str;

/**
 * Login tanpa kata sandi: kirim tautan sekali pakai ke email (default usulan ADR-003).
 * Token TIDAK dibuat di sini — dibuat oleh worker outbox tepat sebelum email dikirim,
 * sehingga token plaintext tidak pernah tersimpan di DB/antrean.
 */
final class EmailLinkLoginMethod implements LoginMethod
{
    public function __construct(private OutboxWriter $outbox) {}

    public function name(): string
    {
        return 'email_link';
    }

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:120']];
    }

    public function attempt(array $input): LoginResult
    {
        $normalized = User::normalizeEmail($input['email']);

        // Throttle email+IP klien dan email global: diam-diam (tetap 202) agar tidak membedakan akun.
        if (EmailSendThrottle::allow('login-link', $normalized, ClientIp::of(request()))) {
            $user = User::query()->where('normalized_email', $normalized)->first();

            if ($user?->isActive()) {
                $this->outbox->enqueue($user, 'auth.login_link', 'auth.login_link:'.$user->id.':'.Str::ulid());
            }
        }

        return LoginResult::linkSent();
    }
}
