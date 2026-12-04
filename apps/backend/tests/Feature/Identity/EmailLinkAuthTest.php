<?php

/**
 * E03 — login email-link (default ADR-003), verifikasi token (§16), sesi BFF (§5), AC06 dasar.
 */

use App\Models\User;
use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Mail\AuthLinkMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['bukajalan.login_method' => 'email_link']);
    Mail::fake();
});

/** Jalankan worker outbox dan ambil token dari tautan email terakhir. */
function sendOutboxAndExtractToken(): string
{
    test()->artisan('outbox:dispatch')->assertSuccessful();

    $mail = Mail::sent(AuthLinkMail::class)->last();
    expect($mail)->not->toBeNull();
    preg_match('/#t=([A-Za-z0-9]{64})$/', $mail->actionUrl, $m);

    return $m[1];
}

it('menolak panggilan auth tanpa secret BFF yang benar', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'a@example.test'])
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');

    $this->postJson('/api/v1/auth/login', ['email' => 'a@example.test'], ['X-BFF-Auth' => 'salah'])
        ->assertUnauthorized();
});

it('melaporkan mekanisme login yang aktif', function () {
    $this->getJson('/api/v1/auth/config')->assertOk()->assertJsonPath('data.login_method', 'email_link');
});

it('memberi respons identik untuk email terdaftar dan tidak terdaftar (anti-enumerasi)', function () {
    User::factory()->create(['email' => 'ada@example.test']);

    $known = $this->postJson('/api/v1/auth/login', ['email' => 'ADA@example.test '], bffHeaders());
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'tidak-ada@example.test'], bffHeaders());

    $known->assertStatus(202);
    $unknown->assertStatus(202);
    expect($known->json())->toBe($unknown->json())
        ->and(DB::table('notification_outbox')->count())->toBe(1);
});

it('tidak mengirim tautan untuk akun nonaktif', function () {
    User::factory()->create(['email' => 'off@example.test', 'status' => 'disabled']);

    $this->postJson('/api/v1/auth/login', ['email' => 'off@example.test'], bffHeaders())->assertStatus(202);

    expect(DB::table('notification_outbox')->count())->toBe(0);
});

it('membuat token saat email dikirim dan hanya menyimpan hash-nya', function () {
    User::factory()->create(['email' => 'p@example.test']);
    $this->postJson('/api/v1/auth/login', ['email' => 'p@example.test'], bffHeaders());

    // Sebelum dikirim: belum ada token sama sekali; outbox tanpa payload.
    expect(DB::table('email_verification_tokens')->count())->toBe(0);

    $token = sendOutboxAndExtractToken();
    $mail = Mail::sent(AuthLinkMail::class)->last();

    expect($mail->actionUrl)->toStartWith('https://portal.test/verifikasi-email#t=')
        ->and($mail->actionUrl)->not->toContain('?t=')
        ->and($mail->hasTo('p@example.test'))->toBeTrue()
        ->and(DB::table('email_verification_tokens')->value('token_hash'))->toBe(TokenService::hash($token))
        ->and(DB::table('email_verification_tokens')->where('token_hash', $token)->exists())->toBeFalse()
        ->and(DB::table('notification_outbox')->value('status'))->toBe('sent');
});

it('mengonsumsi token sekali via POST, memverifikasi email, dan membuka sesi', function () {
    Event::fake([EmailVerified::class]);
    $user = User::factory()->unverified()->create(['email' => 'v@example.test']);
    $this->postJson('/api/v1/auth/login', ['email' => 'v@example.test'], bffHeaders());
    $token = sendOutboxAndExtractToken();

    $res = $this->postJson('/api/v1/auth/verify-email', ['token' => $token], bffHeaders())->assertOk();

    expect($res->json('data.status'))->toBe('verified')
        ->and($res->json('data.session.token'))->toHaveLength(64)
        ->and($user->fresh()->email_verified_at)->not->toBeNull();
    Event::assertDispatched(EmailVerified::class, fn ($e) => $e->userId === $user->id && $e->purpose === 'login');

    // Sekali pakai.
    $this->postJson('/api/v1/auth/verify-email', ['token' => $token], bffHeaders())
        ->assertStatus(422)->assertJsonPath('error.code', 'TOKEN_INVALID');
});

it('tidak mengonsumsi token lewat GET (email scanner)', function () {
    $this->getJson('/api/v1/auth/verify-email?token='.str_repeat('a', 64), bffHeaders())->assertStatus(405);
});

it('menolak token kedaluwarsa', function () {
    $user = User::factory()->create();
    $token = app(TokenService::class)->issue($user, 'login');
    $this->travel(31)->minutes();

    $this->postJson('/api/v1/auth/verify-email', ['token' => $token], bffHeaders())->assertStatus(422);
});

it('membatalkan tautan lama saat tautan baru diterbitkan', function () {
    $user = User::factory()->create();
    $old = app(TokenService::class)->issue($user, 'login');
    $new = app(TokenService::class)->issue($user, 'login');

    $this->postJson('/api/v1/auth/verify-email', ['token' => $old], bffHeaders())->assertStatus(422);
    $this->postJson('/api/v1/auth/verify-email', ['token' => $new], bffHeaders())->assertOk();
});

it('membatasi pengiriman tautan per email tanpa mengubah respons', function () {
    User::factory()->create(['email' => 'spam@example.test']);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => 'spam@example.test'], bffHeaders())->assertStatus(202);
    }

    expect(DB::table('notification_outbox')->count())->toBe(3);
});

it('mewajibkan sesi untuk /me dan hanya mengembalikan data milik sendiri (AC06)', function () {
    $a = User::factory()->create(['name' => 'Peserta A', 'email' => 'a@example.test']);
    User::factory()->create(['name' => 'Peserta B', 'email' => 'b@example.test']);

    $this->getJson('/api/v1/me', bffHeaders())->assertUnauthorized();

    $res = $this->getJson('/api/v1/me', bffHeaders(sessionFor($a)) + ['X-User-Id' => 'b'])->assertOk();

    expect($res->json('data.name'))->toBe('Peserta A')
        ->and($res->json('data'))->not->toHaveKeys(['id', 'password', 'normalized_email']);
});

it('mengabaikan X-Session-Ref yang tidak datang dari BFF', function () {
    $token = sessionFor(User::factory()->create());

    $this->getJson('/api/v1/me', ['X-Session-Ref' => $token, 'Accept' => 'application/json'])->assertUnauthorized();
});

it('mencabut sesi di server saat logout', function () {
    $token = sessionFor(User::factory()->create());

    $this->postJson('/api/v1/auth/logout', [], bffHeaders($token))->assertNoContent();
    $this->getJson('/api/v1/me', bffHeaders($token))->assertUnauthorized();
});

it('menolak sesi kedaluwarsa dan sesi akun nonaktif', function () {
    $user = User::factory()->create();
    $token = sessionFor($user);

    $user->forceFill(['status' => 'disabled'])->save();
    $this->getJson('/api/v1/me', bffHeaders($token))->assertUnauthorized();

    $user->forceFill(['status' => 'active'])->save();
    $this->travel(169)->hours();
    $this->getJson('/api/v1/me', bffHeaders($token))->assertUnauthorized();
});

it('menerbitkan token sesi baru setiap login (anti session fixation)', function () {
    $user = User::factory()->create();

    expect(sessionFor($user))->not->toBe(sessionFor($user));
});
