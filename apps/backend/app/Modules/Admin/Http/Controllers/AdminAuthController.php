<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Services\StaffAuth;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Identity\Support\Totp;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Login staf: sandi → MFA (setup sekali, lalu tantangan setiap login) → Admin Center.
 * Session diregenerasi pada setiap peningkatan hak (anti session fixation).
 */
class AdminAuthController extends Controller
{
    public function __construct(private StaffAuth $auth, private AuditLogger $audit) {}

    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:120'], 'password' => ['required', 'string', 'max:200']]);

        $key = 'admin-login:'.hash('sha256', strtolower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }

        $user = $this->auth->attempt($data['email'], $data['password']);
        if ($user === null) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        RateLimiter::clear($key);

        Auth::guard('staff')->login($user);
        $request->session()->regenerate();
        $request->session()->put('staff.mfa_passed', false);

        return redirect()->route('admin.mfa');
    }

    public function showMfa(Request $request): Response
    {
        $user = $request->user('staff');

        if ($this->auth->confirmedMfa($user) === null) {
            $secret = $this->auth->startEnrollment($user);

            return Inertia::render('Auth/MfaSetup', [
                'secret' => trim(chunk_split($secret, 4, ' ')),
                'otpauth' => Totp::provisioningUri($secret, $user->email),
            ]);
        }

        return Inertia::render('Auth/MfaChallenge');
    }

    public function confirmMfa(Request $request): RedirectResponse|Response
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user('staff');

        if ($this->auth->confirmedMfa($user) === null) {
            $codes = $this->auth->confirmEnrollment($user, $data['code']);
            if ($codes === null) {
                throw ValidationException::withMessages(['code' => 'Kode tidak cocok. Pastikan jam perangkat sesuai, lalu coba lagi.']);
            }
            $this->passMfa($request, 'staff.mfa_enrolled');

            return Inertia::render('Auth/RecoveryCodes', ['codes' => $codes]);
        }

        $key = 'admin-mfa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }
        if (! $this->auth->verifyChallenge($user, $data['code'])) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['code' => 'Kode tidak valid atau sudah dipakai.']);
        }
        RateLimiter::clear($key);
        $this->passMfa($request, 'staff.login');

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /** Halaman atur sandi dari undangan; token ada di fragment URL dan dikirim via POST. */
    public function showSetPassword(): Response
    {
        return Inertia::render('Auth/SetPassword', ['minLength' => 12]);
    }

    public function setPassword(Request $request, TokenService $tokens): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        $ok = DB::transaction(function () use ($tokens, $data) {
            $token = $tokens->consume($data['token'], ['password_reset']);
            if ($token === null || ! $token->user?->isActive() || ! $this->auth->isStaff($token->user)) {
                return false;
            }
            $token->user->forceFill([
                'password' => $data['password'],
                'email_verified_at' => $token->user->email_verified_at ?? now(),
            ])->save();
            DB::table('sessions')->where('user_id', $token->user->id)->delete(); // cabut sesi staf lama
            $this->audit->record($token->user->id, 'staff.password_set', 'user', $token->user->id);

            return true;
        });

        if (! $ok) {
            throw ValidationException::withMessages(['token' => 'Tautan tidak valid, sudah dipakai, atau kedaluwarsa.']);
        }

        return redirect()->route('admin.login')->with('success', 'Kata sandi tersimpan. Silakan masuk.');
    }

    private function passMfa(Request $request, string $action): void
    {
        $request->session()->regenerate();
        $request->session()->put('staff.mfa_passed', true);
        $this->audit->record($request->user('staff')->id, $action, 'user', $request->user('staff')->id);
    }
}
