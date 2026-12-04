<?php

/**
 * E07 — Admin Center: session staf terpisah + MFA TOTP wajib (Blueprint §5, §9, §16; AC13 dasar).
 */

use App\Models\User;
use App\Modules\Admin\Services\StaffAuth;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Models\StaffMfa;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Identity\Support\Totp;
use App\Modules\Notification\Mail\AuthLinkMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function staffUser(string $password = 'SandiStaf2026x', string $role = 'super_admin'): User
{
    $u = User::factory()->create(['email' => 'staf@example.test']);
    $u->forceFill(['password' => $password])->save();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => 'global']);

    return $u;
}

/** Login sandi + aktivasi MFA; kembalikan secret. */
function loginWithMfa(User $user, string $password = 'SandiStaf2026x'): string
{
    test()->post('/admin/masuk', ['email' => $user->email, 'password' => $password])->assertRedirect('/admin/mfa');
    test()->get('/admin/mfa')->assertOk();
    $secret = StaffMfa::query()->where('user_id', $user->id)->value('secret');
    test()->post('/admin/mfa', ['code' => Totp::code($secret, Totp::step())])->assertOk();

    return $secret;
}

it('mengarahkan tamu ke halaman masuk admin', function () {
    $this->get('/admin')->assertRedirect('/admin/masuk');
    $this->get('/admin/masuk')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Auth/Login'));
});

it('memberi pesan identik untuk sandi salah, email tak dikenal, dan peserta non-staf', function () {
    staffUser();
    $participant = User::factory()->create(['email' => 'peserta@example.test']);
    $participant->forceFill(['password' => 'SandiPeserta2026'])->save();

    foreach ([['staf@example.test', 'salah'], ['siapa@example.test', 'apa'], ['peserta@example.test', 'SandiPeserta2026']] as [$email, $pw]) {
        $this->from('/admin/masuk')->post('/admin/masuk', ['email' => $email, 'password' => $pw])
            ->assertRedirect('/admin/masuk')->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
    }
    $this->assertGuest('staff');
});

it('mewajibkan MFA sebelum Overview', function () {
    $user = staffUser();
    $this->post('/admin/masuk', ['email' => $user->email, 'password' => 'SandiStaf2026x'])->assertRedirect('/admin/mfa');

    $this->get('/admin')->assertRedirect('/admin/mfa');
    $this->get('/admin/mfa')->assertInertia(fn (Assert $p) => $p->component('Auth/MfaSetup')->has('secret')->has('otpauth'));
});

it('mengaktifkan MFA dengan kode TOTP, menampilkan kode pemulihan sekali, lalu membuka Overview', function () {
    $user = staffUser();
    $this->post('/admin/masuk', ['email' => $user->email, 'password' => 'SandiStaf2026x']);
    $this->get('/admin/mfa');
    $secret = StaffMfa::query()->where('user_id', $user->id)->value('secret');

    $this->post('/admin/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/mfa', ['code' => Totp::code($secret, Totp::step())])
        ->assertInertia(fn (Assert $p) => $p->component('Auth/RecoveryCodes')->has('codes', 8));

    $this->get('/admin')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Dashboard')->where('staff.name', $user->name)->missing('staff.email'))
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect(DB::table('staff_mfa')->value('secret'))->not->toContain(str_replace(' ', '', $secret))
        ->and(DB::table('staff_recovery_codes')->where('user_id', $user->id)->count())->toBe(8)
        ->and(DB::table('audit_logs')->where('action', 'staff.mfa_enrolled')->count())->toBe(1);
});

it('menolak pemakaian ulang kode TOTP yang sama (replay)', function () {
    $user = staffUser();
    $secret = loginWithMfa($user);
    $used = Totp::code($secret, Totp::step());
    $this->post('/admin/keluar');

    $this->post('/admin/masuk', ['email' => $user->email, 'password' => 'SandiStaf2026x']);
    $this->get('/admin/mfa')->assertInertia(fn (Assert $p) => $p->component('Auth/MfaChallenge'));
    $this->post('/admin/mfa', ['code' => $used])->assertSessionHasErrors('code');
    $this->get('/admin')->assertRedirect('/admin/mfa');
});

it('menerima kode pemulihan sekali saja', function () {
    $user = staffUser();
    loginWithMfa($user);
    $codes = app(StaffAuth::class)->regenerateRecoveryCodes($user);
    $this->post('/admin/keluar');

    $this->post('/admin/masuk', ['email' => $user->email, 'password' => 'SandiStaf2026x']);
    $this->post('/admin/mfa', ['code' => strtoupper($codes[0])])->assertRedirect('/admin');
    $this->post('/admin/keluar');

    $this->post('/admin/masuk', ['email' => $user->email, 'password' => 'SandiStaf2026x']);
    $this->post('/admin/mfa', ['code' => $codes[0]])->assertSessionHasErrors('code');
});

it('mengeluarkan staf yang role-nya dicabut', function () {
    $user = staffUser();
    loginWithMfa($user);
    RoleAssignment::query()->where('user_id', $user->id)->delete();

    $this->get('/admin')->assertRedirect('/admin/masuk');
    $this->assertGuest('staff');
});

it('mengundang staf: email bertautan fragment, atur sandi kuat, lalu wajib MFA', function () {
    Mail::fake();
    config(['app.url' => 'https://admin.test']);

    $this->artisan('staff:invite', ['email' => 'baru@example.test', 'name' => 'Fasilitator Baru', 'role' => 'super_admin'])->assertSuccessful();
    $this->artisan('outbox:dispatch');

    $url = Mail::sent(AuthLinkMail::class)->sole()->actionUrl;
    expect($url)->toStartWith('https://admin.test/admin/atur-sandi#t=');
    $token = substr($url, -64);

    $this->post('/admin/atur-sandi', ['token' => $token, 'password' => 'lemah', 'password_confirmation' => 'lemah'])->assertSessionHasErrors('password');
    $this->post('/admin/atur-sandi', ['token' => $token, 'password' => 'SandiKuat2026x', 'password_confirmation' => 'SandiKuat2026x'])
        ->assertRedirect('/admin/masuk');

    $this->post('/admin/masuk', ['email' => 'baru@example.test', 'password' => 'SandiKuat2026x'])->assertRedirect('/admin/mfa');
    expect(DB::table('audit_logs')->where('action', 'role.assigned')->count())->toBe(1);
});

it('menolak kombinasi role/scope tidak sah saat undangan', function () {
    $this->artisan('staff:invite', ['email' => 'x@example.test', 'name' => 'X', 'role' => 'facilitator', 'scope_type' => 'global'])->assertFailed();
});

it('tidak memakai token atur sandi peserta untuk akun non-staf', function () {
    $participant = User::factory()->create();
    $token = app(TokenService::class)->issue($participant, 'password_reset');

    $this->post('/admin/atur-sandi', ['token' => $token, 'password' => 'SandiKuat2026x', 'password_confirmation' => 'SandiKuat2026x'])
        ->assertSessionHasErrors('token');
});

it('memisahkan sesi admin dari API peserta', function () {
    $user = staffUser();
    loginWithMfa($user);

    // Sesi admin (cookie) tidak memberi akses ke API peserta tanpa BFF + sesi peserta.
    $this->getJson('/api/v1/me')->assertUnauthorized();
});
