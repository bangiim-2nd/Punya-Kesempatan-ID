<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Contracts\LoginMethod;
use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Identity\Support\ClientIp;
use App\Modules\Identity\Support\EmailSendThrottle;
use App\Modules\Notification\Services\OutboxWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Autentikasi peserta (Blueprint §12, §16; ADR-003).
 *
 * Semua endpoint di sini (kecuali /auth/config) hanya dapat dipanggil BFF.
 * Token sesi dikembalikan HANYA ke BFF, yang menyimpannya di cookie HttpOnly
 * dan tidak pernah meneruskannya ke browser.
 */
class AuthController extends Controller
{
    public function __construct(
        private SessionManager $sessions,
        private TokenService $tokens,
    ) {}

    /** Publik: memberi tahu portal form login mana yang ditampilkan. */
    public function config(LoginMethod $method): JsonResponse
    {
        return response()->json(['data' => [
            'login_method' => $method->name(),
            'password_min_length' => (int) config('bukajalan.password.min_length'),
            'privacy_notice_version' => (string) config('bukajalan.privacy_notice_version'),
        ]]);
    }

    public function login(Request $request, LoginMethod $method): JsonResponse
    {
        $input = $request->validate($method->rules());
        $result = $method->attempt($input);

        return match ($result->outcome) {
            'link_sent' => response()->json(['data' => ['status' => 'link_sent']], 202),
            'authenticated' => $this->sessionResponse($result->user, ['status' => 'authenticated']),
            default => $this->error(401, 'INVALID_CREDENTIALS', 'Email atau kata sandi tidak sesuai.'),
        };
    }

    /** POST — konsumsi token verifikasi/login. GET tidak pernah mengonsumsi token (§16). */
    public function verifyEmail(Request $request, LoginMethod $method): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);

        // Konsumsi token + tandai terverifikasi dalam SATU transaksi (review QA E03 M4):
        // bila penyimpanan gagal, token tidak ikut terbakar.
        $token = DB::transaction(function () use ($data) {
            $token = $this->tokens->consume($data['token'], ['verify_email', 'login']);
            if ($token === null || ! $token->user?->isActive()) {
                return null;
            }

            if ($token->user->email_verified_at === null) {
                $token->user->forceFill(['email_verified_at' => now()])->save();
            }

            // Listener E04 wajib idempoten: event juga muncul pada setiap login email-link.
            DB::afterCommit(fn () => event(new EmailVerified($token->user->id, $token->purpose, $token->subject_id)));

            return $token;
        });

        if ($token === null) {
            return $this->invalidToken();
        }

        $user = $token->user;

        return $this->sessionResponse($user, [
            'status' => 'verified',
            'purpose' => $token->purpose,
            'needs_password' => $method->name() === 'password' && $user->password === null,
            'next_path' => $this->nextPathAfterVerify($user, $token->purpose, $token->subject_id),
        ]);
    }

    /** Verifikasi pendaftaran → halaman status program terkait; selain itu paspor. */
    private function nextPathAfterVerify(User $user, string $purpose, ?string $subjectId): string
    {
        if ($purpose === 'verify_email' && $subjectId !== null) {
            $slug = DB::table('registrations')
                ->join('programs', 'programs.id', '=', 'registrations.program_id')
                ->where('registrations.user_id', $user->id)
                ->where('registrations.id', $subjectId)
                ->value('programs.slug');

            if (is_string($slug) && preg_match('/^[a-z0-9-]{1,60}$/', $slug)) {
                return "/buka-jalan/{$slug}/konfirmasi";
            }
        }

        return '/buka-jalan/paspor';
    }

    /** Hanya pada mode password. Selalu 202 — tidak membocorkan akun. */
    public function forgotPassword(Request $request, LoginMethod $method, OutboxWriter $outbox): JsonResponse
    {
        $this->requirePasswordMode($method);
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:120']]);

        $normalized = User::normalizeEmail($data['email']);

        if (EmailSendThrottle::allow('pw-reset', $normalized, ClientIp::of($request))) {
            $user = User::query()->where('normalized_email', $normalized)->first();
            // Akun staf: kredensial Admin Center hanya lewat undangan staf (ADR-016) — tetap 202 generik.
            if ($user?->isActive() && ! $user->roleAssignments()->exists()) {
                $outbox->enqueue($user, 'auth.password_reset', 'auth.password_reset:'.$user->id.':'.Str::ulid());
            }
        }

        return response()->json(['data' => ['status' => 'link_sent']], 202);
    }

    /** Hanya pada mode password: token password_reset → kata sandi baru → sesi baru. */
    public function resetPassword(Request $request, LoginMethod $method): JsonResponse
    {
        $this->requirePasswordMode($method);
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:200', Password::min((int) config('bukajalan.password.min_length'))->letters()->numbers()],
        ]);

        $user = DB::transaction(function () use ($data) {
            $token = $this->tokens->consume($data['token'], ['password_reset']);
            if ($token === null || ! $token->user?->isActive() || $token->user->roleAssignments()->exists()) {
                return null;
            }

            $user = $token->user;
            $newlyVerified = $user->email_verified_at === null;
            $user->forceFill([
                'password' => $data['password'],
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            // Tautan sandi membuktikan kepemilikan email → kontrak E04 (review QA E03 P2).
            if ($newlyVerified) {
                DB::afterCommit(fn () => event(new EmailVerified($user->id, 'password_reset')));
            }

            // Ganti sandi = cabut semua sesi lama (peserta & admin).
            $this->sessions->revokeAllFor($user);
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return $user;
        });

        if ($user === null) {
            return $this->invalidToken();
        }

        return $this->sessionResponse($user, ['status' => 'password_set']);
    }

    public function logout(Request $request): Response
    {
        $this->sessions->revoke($request->headers->get('X-Session-Ref'));

        return response()->noContent();
    }

    private function sessionResponse(User $user, array $data): JsonResponse
    {
        $session = $this->sessions->start($user);

        return response()->json(['data' => $data + [
            'session' => [
                'token' => $session['token'],
                'expires_at' => $session['expires_at']->toIso8601ZuluString(),
            ],
        ]]);
    }

    private function requirePasswordMode(LoginMethod $method): void
    {
        if ($method->name() !== 'password') {
            throw new NotFoundHttpException;
        }
    }

    private function invalidToken(): JsonResponse
    {
        return $this->error(422, 'TOKEN_INVALID', 'Tautan tidak valid, sudah dipakai, atau kedaluwarsa. Minta tautan baru.');
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['error' => [
            'code' => $code,
            'message' => $message,
            'fields' => new \stdClass,
            'request_id' => request()->headers->get('X-Request-Id'),
        ]], $status);
    }
}
