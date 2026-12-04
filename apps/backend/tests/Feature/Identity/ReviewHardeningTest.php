<?php

/**
 * Regresi temuan review E03 (bj-qa & bj-privacy-guard):
 * rate limit per klien, throttle email/akun, EmailVerified pada reset, sesi lain,
 * prune, lease outbox, dan redaksi exception.
 */

use App\Models\User;
use App\Modules\Identity\Events\EmailVerified;
use App\Modules\Identity\Http\Middleware\VerifyBffRequest;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Identity\Support\ClientIp;
use App\Modules\Notification\Services\OutboxDispatcher;
use App\Modules\Notification\Services\OutboxWriter;
use App\Support\Logging\RedactLogTap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Monolog\Handler\TestHandler;

it('membatasi auth per IP klien, bukan per IP server BFF (B1)', function () {
    // 12 klien berbeda lewat satu IP BFF: tidak boleh saling menghabiskan kuota.
    foreach (range(1, 12) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->postJson('/api/v1/auth/login', ['email' => "u{$i}@example.test"], bffHeaders() + ['X-Client-IP' => "203.0.113.{$i}"])
            ->assertStatus(202);
    }

    // Satu klien yang sama tetap dibatasi 10/menit.
    $statuses = collect(range(1, 12))->map(fn ($i) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->postJson('/api/v1/auth/login', ['email' => "s{$i}@example.test"], bffHeaders() + ['X-Client-IP' => '198.51.100.7'])
        ->status());

    expect($statuses->filter(fn ($s) => $s === 429)->count())->toBe(2);
});

it('hanya mempercayai X-Client-IP pada request yang lolos verifikasi BFF', function () {
    $plain = Request::create('/x', server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_CLIENT_IP' => '203.0.113.9']);
    expect(ClientIp::of($plain))->toBe('10.0.0.5');

    $plain->attributes->set(VerifyBffRequest::ATTRIBUTE, true);
    expect(ClientIp::of($plain))->toBe('203.0.113.9');

    $bad = Request::create('/x', server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_CLIENT_IP' => 'bukan-ip']);
    $bad->attributes->set(VerifyBffRequest::ATTRIBUTE, true);
    expect(ClientIp::of($bad))->toBe('10.0.0.5');
});

it('tidak membiarkan pihak lain menghabiskan kuota tautan pemilik akun (P3)', function () {
    config(['bukajalan.login_method' => 'email_link']);
    User::factory()->create(['email' => 'korban@example.test']);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => 'korban@example.test'], bffHeaders() + ['X-Client-IP' => '198.51.100.66']);
    }
    expect(DB::table('notification_outbox')->count())->toBe(3);

    // Pemilik dari IP lain masih bisa meminta tautan.
    $this->postJson('/api/v1/auth/login', ['email' => 'korban@example.test'], bffHeaders() + ['X-Client-IP' => '203.0.113.20'])
        ->assertStatus(202);
    expect(DB::table('notification_outbox')->count())->toBe(4);
});

it('mengunci sementara login sandi per akun dengan respons identik (B4)', function () {
    config(['bukajalan.login_method' => 'password']);
    $user = User::factory()->create(['email' => 'pw@example.test']);
    $user->forceFill(['password' => 'rahasia12345'])->save();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/login', ['email' => 'pw@example.test', 'password' => 'salah'.$i.'abc'],
            bffHeaders() + ['X-Client-IP' => "203.0.113.{$i}"])->assertUnauthorized();
    }

    // Sandi benar pun ditolak selama terkunci, dengan pesan yang sama.
    $locked = $this->postJson('/api/v1/auth/login', ['email' => 'pw@example.test', 'password' => 'rahasia12345'],
        bffHeaders() + ['X-Client-IP' => '203.0.113.99']);
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'siapa@example.test', 'password' => 'apa-saja123'],
        bffHeaders() + ['X-Client-IP' => '203.0.113.98']);

    $locked->assertUnauthorized();
    expect($locked->json('error.message'))->toBe($unknown->json('error.message'));

    $this->travel(16)->minutes();
    $this->postJson('/api/v1/auth/login', ['email' => 'pw@example.test', 'password' => 'rahasia12345'],
        bffHeaders() + ['X-Client-IP' => '203.0.113.99'])->assertOk();
});

it('memicu EmailVerified saat reset sandi memverifikasi email (kontrak E04)', function () {
    config(['bukajalan.login_method' => 'password']);
    Event::fake([EmailVerified::class]);
    $user = User::factory()->unverified()->create();
    $token = app(TokenService::class)->issue($user, 'password_reset');

    $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'password' => 'SandiBaru2026'], bffHeaders())->assertOk();

    Event::assertDispatched(EmailVerified::class, fn ($e) => $e->userId === $user->id && $e->purpose === 'password_reset');
});

it('mencabut sesi lain tetapi bukan sesi saat ini saat mengatur sandi', function () {
    config(['bukajalan.login_method' => 'password']);
    $user = User::factory()->create();
    $current = sessionFor($user);
    $other = sessionFor($user);

    $this->postJson('/api/v1/me/password', ['password' => 'SandiAwal2026', 'password_confirmation' => 'SandiAwal2026'], bffHeaders($current))
        ->assertOk();

    // Guard request menyimpan user antar-request dalam satu test; di produksi tiap request baru.
    app('auth')->forgetGuards();

    expect(DB::table('participant_sessions')->where('token_hash', TokenService::hash($other))->value('revoked_at'))->not->toBeNull()
        ->and(DB::table('participant_sessions')->where('token_hash', TokenService::hash($current))->value('revoked_at'))->toBeNull();
    $this->getJson('/api/v1/me', bffHeaders($other))->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', bffHeaders($current))->assertOk();
});

it('identity:prune hanya menghapus token dan sesi usang', function () {
    $user = User::factory()->create();
    $tokens = app(TokenService::class);
    $tokens->issue($user, 'login');
    $this->travel(2)->days();
    $fresh = $tokens->issue($user, 'verify_email');
    $active = sessionFor($user);
    $old = sessionFor($user);
    DB::table('participant_sessions')->where('token_hash', TokenService::hash($old))
        ->update(['revoked_at' => now()->subDays(8), 'last_seen_at' => now()->subDays(8)]);

    $this->artisan('identity:prune')->assertSuccessful();

    expect(DB::table('email_verification_tokens')->count())->toBe(1)
        ->and(DB::table('email_verification_tokens')->value('token_hash'))->toBe(TokenService::hash($fresh))
        ->and(DB::table('participant_sessions')->count())->toBe(1);
    $this->getJson('/api/v1/me', bffHeaders($active))->assertOk();
});

it('tidak mengirim baris outbox yang sedang di-lease worker lain', function () {
    Mail::fake();
    app(OutboxWriter::class)->enqueue(User::factory()->create(), 'auth.login_link', 'evt-lease');
    DB::table('notification_outbox')->update(['attempts' => 1, 'next_attempt_at' => now()->addMinutes(5)]);

    expect(app(OutboxDispatcher::class)->dispatchDue())->toBe(['sent' => 0, 'failed' => 0]);
    Mail::assertNothingSent();
});

it('menandai gagal tanpa retry bila penerima nonaktif', function () {
    Mail::fake();
    $user = User::factory()->create(['status' => 'disabled']);
    app(OutboxWriter::class)->enqueue($user, 'auth.login_link', 'evt-gone');

    app(OutboxDispatcher::class)->dispatchDue();

    expect(DB::table('notification_outbox')->first())
        ->status->toBe('failed')
        ->last_error_code->toBe('RECIPIENT_GONE');
    Mail::assertNothingSent();
});

it('menyamarkan exception di konteks log, termasuk previous (B3)', function () {
    config(['logging.channels.bj_exc_probe' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'tap' => [RedactLogTap::class]]]);
    $logger = Log::channel('bj_exc_probe');

    $logger->error('gagal', ['exception' => new RuntimeException('kirim ke a@b.id', 0, new LogicException('token=abc123 untuk c@d.id'))]);

    $record = $logger->getLogger()->getHandlers()[0]->getRecords()[0];
    $encoded = json_encode($record->context);
    expect($encoded)->not->toContain('a@b.id')->not->toContain('c@d.id')->not->toContain('abc123')
        ->and($record->context['exception']['class'])->toBe(RuntimeException::class);
});
