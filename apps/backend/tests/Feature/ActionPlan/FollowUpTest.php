<?php

/**
 * E06 — Follow-up D+7/30/90 (§8.4): AC11 (timezone, opt-out menghentikan pengingat).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Notification\Mail\RegistrationStatusMail;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    Mail::fake();
    // Jadwal usulan blueprint: 19 Des 2026 19.30 WIB.
    $this->program = Program::query()->create([
        'product_id' => Product::query()->value('id'), 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published',
        'starts_at' => CarbonImmutable::parse('2026-12-19 19:30', 'Asia/Jakarta')->utc(),
    ]);
    $lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10, 'status' => 'open']);
    $this->user = User::factory()->create();
    $reg = Registration::query()->create(['user_id' => $this->user->id, 'program_id' => $this->program->id, 'lab_id' => $lab->id, 'status' => 'confirmed']);
    $this->passport = Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    $this->token = sessionFor($this->user);
    $this->consents = app(ConsentService::class);
});

function wibDates(Passport $passport): array
{
    return FollowUp::query()->where('passport_id', $passport->id)->orderBy('checkpoint_days')->get()
        ->mapWithKeys(fn ($f) => [$f->checkpoint_days => $f->due_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i')])->all();
}

it('menjadwalkan D+7/30/90 dari tanggal kegiatan WIB (26 Des, 18 Jan, 19 Mar) — AC11', function () {
    $this->consents->grant($this->user, 'follow_up');

    $this->artisan('followups:schedule')->assertSuccessful();
    $this->artisan('followups:schedule')->assertSuccessful(); // idempoten

    expect(wibDates($this->passport))->toBe([7 => '2026-12-26 09:00', 30 => '2027-01-18 09:00', 90 => '2027-03-19 09:00'])
        ->and(FollowUp::query()->count())->toBe(3)
        ->and(FollowUp::query()->pluck('status')->unique()->all())->toBe(['scheduled']);
});

it('menggeser checkpoint terjadwal bila tanggal program berubah', function () {
    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');

    $this->program->forceFill(['starts_at' => CarbonImmutable::parse('2027-01-09 09:00', 'Asia/Jakarta')->utc()])->save();
    $this->artisan('followups:schedule');

    expect(wibDates($this->passport)[7])->toBe('2027-01-16 09:00');
});

it('tanpa consent follow_up: checkpoint dibuat opted_out dan tidak ada pengingat', function () {
    $this->artisan('followups:schedule');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'));

    $this->artisan('followups:remind')->assertSuccessful();

    expect(FollowUp::query()->pluck('status')->unique()->all())->toBe(['opted_out'])
        ->and(DB::table('notification_outbox')->count())->toBe(0);
});

it('mengirim satu pengingat per checkpoint yang jatuh tempo, tanpa isi rencana', function () {
    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'));

    $this->artisan('followups:remind');
    $this->artisan('followups:remind'); // tidak dobel
    $this->artisan('outbox:dispatch');

    $mail = Mail::sent(RegistrationStatusMail::class)->sole();
    expect($mail->subjectLine)->toBe('Cek langkahmu: D+7')
        ->and($mail->actionUrl)->toBe('https://portal.test/buka-jalan/paspor/tindak-lanjut')
        ->and(DB::table('notification_outbox')->where('template', 'followup.reminder')->count())->toBe(1);
});

it('opt-out menghentikan pengingat dan membatalkan email yang masih antre (AC11)', function () {
    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'));
    $this->artisan('followups:remind'); // antre, belum terkirim

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/me/consents/follow_up/withdraw', [], bffHeaders(sessionFor($this->user)))->assertOk();
    $this->artisan('outbox:dispatch');

    expect(FollowUp::query()->pluck('status')->unique()->all())->toBe(['opted_out'])
        ->and(DB::table('notification_outbox')->value('last_error_code'))->toBe('OPTED_OUT');
    Mail::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2027-01-18 10:00', 'Asia/Jakarta'));
    $this->artisan('followups:remind');
    expect(DB::table('notification_outbox')->count())->toBe(1);
});

it('membatalkan pengingat saat kirim bila consent sudah dicabut di sela antre', function () {
    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'));
    $this->artisan('followups:remind');
    DB::table('consents')->update(['withdrawn_at' => now()]); // bypass listener (mis. data lama)

    $this->artisan('outbox:dispatch');

    Mail::assertNothingSent();
    expect(DB::table('notification_outbox')->value('last_error_code'))->toBe('NO_LONGER_RELEVANT');
});

it('membuka lagi checkpoint yang belum lewat saat peserta kembali opt-in', function () {
    $this->artisan('followups:schedule'); // opted_out semua
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Asia/Jakarta'));

    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');

    expect(FollowUp::query()->orderBy('checkpoint_days')->pluck('status')->all())->toBe(['opted_out', 'scheduled', 'scheduled']);
});

function respond(string $id, string $status, string $token)
{
    app('auth')->forgetGuards();

    return test()->postJson("/api/v1/me/follow-ups/{$id}/responses", ['status' => $status],
        bffHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()]);
}

it('menerima respons sukarela setelah jatuh tempo sebagai self-report (bukan verified)', function () {
    $this->consents->grant($this->user, 'follow_up');
    $this->artisan('followups:schedule');
    $d7 = FollowUp::query()->where('checkpoint_days', 7)->value('id');

    respond($d7, 'in_progress', $this->token)->assertStatus(409); // belum jatuh tempo

    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'));
    $this->token = sessionFor($this->user);
    respond($d7, 'in_progress', $this->token)->assertStatus(409); // belum ada rencana

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/me/passports/{$this->passport->id}/action-plans", ['goal' => 'g', 'action' => 'a'],
        bffHeaders($this->token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    respond($d7, 'self_reported_done', $this->token)->assertOk()->assertJsonPath('data.status', 'responded');
    expect(DB::table('action_plans')->value('progress_status'))->toBe('self_reported_done')
        ->and(DB::table('verifications')->count())->toBe(0);

    $d30 = FollowUp::query()->where('checkpoint_days', 30)->value('id');
    $this->travelTo(CarbonImmutable::parse('2027-01-18 10:00', 'Asia/Jakarta'));
    $this->token = sessionFor($this->user);
    respond($d30, 'skip', $this->token)->assertOk()->assertJsonPath('data.status', 'skipped');
});

it('menyembunyikan checkpoint orang lain (AC06)', function () {
    $this->artisan('followups:schedule');
    $intruder = sessionFor(User::factory()->create());

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/passports/{$this->passport->id}/follow-ups", bffHeaders($intruder))->assertNotFound();
    respond(FollowUp::query()->value('id'), 'skip', $intruder)->assertNotFound();
});
