<?php

/**
 * E03 — driver login `password` (BJ_LOGIN_METHOD=password, ADR-003).
 */

use App\Models\User;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Mail\AuthLinkMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['bukajalan.login_method' => 'password']);
    Mail::fake();
});

function userWithPassword(string $email = 'pw@example.test', string $password = 'rahasia12345'): User
{
    $user = User::factory()->create(['email' => $email]);
    $user->forceFill(['password' => $password])->save();

    return $user;
}

it('melaporkan mode password ke portal', function () {
    $this->getJson('/api/v1/auth/config')->assertJsonPath('data.login_method', 'password');
});

it('masuk dengan kata sandi yang benar dan mengembalikan sesi hanya ke BFF', function () {
    userWithPassword();

    $res = $this->postJson('/api/v1/auth/login', ['email' => 'PW@example.test', 'password' => 'rahasia12345'], bffHeaders())
        ->assertOk()->assertJsonPath('data.status', 'authenticated');

    $this->getJson('/api/v1/me', bffHeaders($res->json('data.session.token')))
        ->assertOk()->assertJsonPath('data.has_password', true);
});

it('memberi pesan identik untuk sandi salah dan email tidak terdaftar', function () {
    userWithPassword();

    $wrong = $this->postJson('/api/v1/auth/login', ['email' => 'pw@example.test', 'password' => 'salah-sekali1'], bffHeaders());
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'siapa@example.test', 'password' => 'salah-sekali1'], bffHeaders());

    $wrong->assertUnauthorized();
    $unknown->assertUnauthorized();
    expect($wrong->json('error.code'))->toBe('INVALID_CREDENTIALS')
        ->and($wrong->json('error.message'))->toBe($unknown->json('error.message'));
});

it('menolak login akun tanpa sandi atau email belum terverifikasi', function () {
    User::factory()->create(['email' => 'nopw@example.test']);
    $unverified = User::factory()->unverified()->create(['email' => 'unv@example.test']);
    $unverified->forceFill(['password' => 'rahasia12345'])->save();

    $this->postJson('/api/v1/auth/login', ['email' => 'nopw@example.test', 'password' => 'apa-saja123'], bffHeaders())->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', ['email' => 'unv@example.test', 'password' => 'rahasia12345'], bffHeaders())->assertUnauthorized();
});

it('mengatur ulang sandi lewat tautan email dan mencabut sesi lama', function () {
    $user = userWithPassword();
    $oldSession = sessionFor($user);

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'pw@example.test'], bffHeaders())->assertStatus(202);
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'siapa@example.test'], bffHeaders())->assertStatus(202);
    $this->artisan('outbox:dispatch')->assertSuccessful();

    $url = Mail::sent(AuthLinkMail::class)->sole()->actionUrl;
    expect($url)->toStartWith('https://portal.test/masuk/atur-sandi#t=');
    $token = substr($url, -64);

    $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'password' => 'pendek'], bffHeaders())
        ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

    $res = $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'password' => 'SandiBaru2026'], bffHeaders())->assertOk();

    $this->getJson('/api/v1/me', bffHeaders($oldSession))->assertUnauthorized();
    $this->getJson('/api/v1/me', bffHeaders($res->json('data.session.token')))->assertOk();
    $this->postJson('/api/v1/auth/login', ['email' => 'pw@example.test', 'password' => 'SandiBaru2026'], bffHeaders())->assertOk();
});

it('menandai needs_password setelah verifikasi email untuk akun tanpa sandi', function () {
    $user = User::factory()->unverified()->create();
    $token = app(TokenService::class)->issue($user, 'verify_email');

    $this->postJson('/api/v1/auth/verify-email', ['token' => $token], bffHeaders())
        ->assertOk()->assertJsonPath('data.needs_password', true);
});

it('mengatur sandi pertama kali dan mewajibkan sandi lama untuk menggantinya', function () {
    $user = User::factory()->create();
    $session = sessionFor($user);

    $this->postJson('/api/v1/me/password', ['password' => 'SandiAwal2026', 'password_confirmation' => 'SandiAwal2026'], bffHeaders($session))
        ->assertOk();

    $this->postJson('/api/v1/me/password', ['password' => 'SandiKedua2026', 'password_confirmation' => 'SandiKedua2026'], bffHeaders($session))
        ->assertStatus(422);

    $this->postJson('/api/v1/me/password', [
        'current_password' => 'SandiAwal2026', 'password' => 'SandiKedua2026', 'password_confirmation' => 'SandiKedua2026',
    ], bffHeaders($session))->assertOk();

    $this->getJson('/api/v1/me', bffHeaders($session))->assertOk(); // sesi aktif tetap
});

it('tidak menyediakan endpoint sandi pada mode email_link', function () {
    config(['bukajalan.login_method' => 'email_link']);
    $session = sessionFor(User::factory()->create());

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'x@example.test'], bffHeaders())->assertNotFound();
    $this->postJson('/api/v1/me/password', ['password' => 'x'], bffHeaders($session))->assertNotFound();
});

it('tidak pernah mengembalikan hash sandi', function () {
    $user = userWithPassword();

    expect($user->toArray())->not->toHaveKey('password')
        ->and(DB::table('users')->value('password'))->not->toBe('rahasia12345');
});
