<?php

/**
 * E04 — registrasi (Blueprint §8.1–8.2): AC02, AC03, AC05, state machine,
 * waitlist & promosi, pembatalan, kedaluwarsa, idempotency, consent, usia.
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Services\TokenService;
use App\Modules\Notification\Mail\AuthLinkMail;
use App\Modules\Notification\Mail\RegistrationStatusMail;
use App\Modules\Registration\Actions\ConfirmRegistration;
use App\Modules\Registration\Models\Registration;
use App\Modules\Registration\RegistrationServiceProvider;
use App\Modules\Registration\Support\RegistrationStateMachine;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    Mail::fake();

    $this->program = Program::query()->create([
        'product_id' => Product::query()->value('id'),
        'slug' => '00', 'title' => 'Buka Jalan 00', 'status' => 'published',
        'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(10)->addHours(2),
        'registration_opens_at' => now()->subDay(), 'registration_closes_at' => now()->addDays(5),
    ]);
    $this->career = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career Lab', 'capacity' => 1, 'status' => 'open']);
    $this->skill = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'skill', 'title' => 'Skill Lab', 'capacity' => 5, 'status' => 'open']);
});

function regPayload(array $override = []): array
{
    return array_merge([
        'name' => 'Peserta Contoh',
        'email' => 'peserta@example.test',
        'lab_code' => 'career',
        'privacy_notice_version' => config('bukajalan.privacy_notice_version'),
        'service_consent' => true,
        'age_confirmed' => true,
        'follow_up_opt_in' => false,
    ], $override);
}

function submitReg(array $override = [], ?string $key = null, array $headers = [])
{
    return test()->postJson('/api/v1/programs/00/registrations', regPayload($override),
        bffHeaders() + ['Idempotency-Key' => $key ?? (string) Str::uuid()] + $headers);
}

/** Simulasikan klik tautan verifikasi di email untuk user ini. */
function verifyEmailOf(string $email): TestResponse
{
    // Token terikat registrasi pending terbaru — sama seperti tautan di email pendaftaran.
    $user = User::query()->where('normalized_email', User::normalizeEmail($email))->firstOrFail();
    $regId = Registration::query()->where('user_id', $user->id)->latest('updated_at')->value('id');
    $token = app(TokenService::class)->issue($user, 'verify_email', $regId);

    return test()->postJson('/api/v1/auth/verify-email', ['token' => $token], bffHeaders());
}

// ---------------------------------------------------------------- AC02 ----

it('menerima pendaftaran valid dengan 202 generik dan status pending', function () {
    submitReg()->assertStatus(202)->assertExactJson(['data' => ['status' => 'received']]);

    $reg = Registration::query()->sole();
    expect($reg->status)->toBe('pending_verification')
        ->and($reg->lab_id)->toBe($this->career->id)
        ->and($reg->age_attested_at)->not->toBeNull()
        ->and(DB::table('notification_outbox')->where('template', 'auth.verify_email')->count())->toBe(1);
});

it('menolak nama/email/lab tidak valid di server (AC02)', function (array $bad, string $field) {
    submitReg($bad)->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'nama kosong' => [['name' => '   '], 'name'],
    'nama > 60' => [['name' => str_repeat('a', 61)], 'name'],
    'email invalid' => [['email' => 'bukan-email'], 'email'],
    'email > 120' => [['email' => str_repeat('a', 110).'@example.test'], 'email'],
    'lab tidak dikenal' => [['lab_code' => 'business'], 'lab_code'],
    'tanpa consent layanan' => [['service_consent' => false], 'service_consent'],
    'tanpa atestasi usia' => [['age_confirmed' => false], 'age_confirmed'],
    'versi notice usang' => [['privacy_notice_version' => 'lama'], 'privacy_notice_version'],
]);

it('menolak lab yang tidak ada pada program dengan INVALID_LAB', function () {
    submitReg(['lab_code' => 'creator'])->assertStatus(422)->assertJsonPath('error.code', 'INVALID_LAB');
});

it('menolak pendaftaran saat program belum dibuka atau sudah ditutup', function (array $window) {
    $this->program->forceFill($window)->save();
    submitReg()->assertStatus(409)->assertJsonPath('error.code', 'REGISTRATION_CLOSED');
})->with([
    'belum dibuka' => [['registration_opens_at' => null]],
    'sudah ditutup' => [['registration_closes_at' => now()->subMinute()]],
]);

it('menyembunyikan program draft dengan 404', function () {
    $this->program->forceFill(['status' => 'draft'])->save();
    submitReg()->assertNotFound();
});

it('mewajibkan Idempotency-Key dan secret BFF', function () {
    $this->postJson('/api/v1/programs/00/registrations', regPayload(), bffHeaders())->assertStatus(428);
    $this->postJson('/api/v1/programs/00/registrations', regPayload(), ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized();
});

// ---------------------------------------------------------------- AC03 ----

it('email terverifikasi + kuota tersedia → satu confirmed dan satu paspor; retry tidak menggandakan (AC03)', function () {
    $key = (string) Str::uuid();
    submitReg([], $key)->assertStatus(202);
    submitReg([], $key)->assertStatus(202)->assertHeader('Idempotent-Replayed', 'true');
    submitReg()->assertStatus(202); // kunci baru, data sama

    verifyEmailOf('peserta@example.test')->assertOk();
    verifyEmailOf('peserta@example.test')->assertOk(); // login berikutnya: idempoten

    $reg = Registration::query()->sole();
    expect($reg->status)->toBe('confirmed')
        ->and(DB::table('passports')->where('registration_id', $reg->id)->count())->toBe(1)
        ->and(DB::table('notification_outbox')->where('template', 'registration.confirmed')->count())->toBe(1);
});

it('menolak kunci idempotency yang sama dengan payload berbeda', function () {
    $key = (string) Str::uuid();
    submitReg([], $key)->assertStatus(202);
    submitReg(['lab_code' => 'skill'], $key)->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
});

it('mengirim email status terkonfirmasi tanpa link Zoom', function () {
    $this->program->forceFill(['joining_info' => 'https://zoom.example/j/rahasia', 'joining_info_released_at' => now()])->save();
    submitReg();
    verifyEmailOf('peserta@example.test');
    $this->artisan('outbox:dispatch')->assertSuccessful();

    $mail = Mail::sent(RegistrationStatusMail::class)->sole();
    expect($mail->subjectLine)->toBe('Pendaftaranmu terkonfirmasi')
        ->and($mail->render())->not->toContain('zoom.example')
        ->and($mail->actionUrl)->toBe('https://portal.test/buka-jalan/00/konfirmasi');
});

it('mengirim tautan verifikasi pendaftaran berbasis fragment', function () {
    submitReg();
    $this->artisan('outbox:dispatch')->assertSuccessful();

    expect(Mail::sent(AuthLinkMail::class)->sole()->actionUrl)->toStartWith('https://portal.test/verifikasi-email#t=');
});

// ------------------------------------------------------ waitlist & usia ----

it('memasukkan ke waitlist bila kuota penuh, tanpa paspor', function () {
    submitReg(['email' => 'a@example.test']);
    submitReg(['email' => 'b@example.test']);
    verifyEmailOf('a@example.test');
    verifyEmailOf('b@example.test');

    $b = Registration::query()->whereRelation('user', 'normalized_email', 'b@example.test')->sole();
    expect($b->status)->toBe('waitlisted')
        ->and($b->waitlisted_at)->not->toBeNull()
        ->and(DB::table('passports')->where('registration_id', $b->id)->exists())->toBeFalse();
});

it('pending tidak memesan kuota', function () {
    submitReg(['email' => 'a@example.test']);
    submitReg(['email' => 'b@example.test']);
    verifyEmailOf('b@example.test'); // b verifikasi lebih dulu → b dapat kursi

    expect(Registration::query()->whereRelation('user', 'normalized_email', 'b@example.test')->value('status'))->toBe('confirmed')
        ->and(Registration::query()->whereRelation('user', 'normalized_email', 'a@example.test')->value('status'))->toBe('pending_verification');
});

// -------------------------------------------------------------- consent ----

it('mencatat consent hanya setelah email terbukti, follow_up terpisah', function () {
    submitReg(['follow_up_opt_in' => true]);
    expect(Consent::query()->count())->toBe(0);

    verifyEmailOf('peserta@example.test');

    expect(Consent::query()->pluck('purpose')->sort()->values()->all())->toBe(['follow_up', 'service']);
});

it('tidak mencatat follow_up bila tidak dipilih', function () {
    submitReg(['follow_up_opt_in' => false]);
    verifyEmailOf('peserta@example.test');

    expect(Consent::query()->pluck('purpose')->all())->toBe(['service']);
});

// ------------------------------------------------- pengambilalihan akun ----

it('tidak mengubah nama akun yang sudah ada dan tetap membalas generik', function () {
    User::factory()->create(['name' => 'Nama Asli', 'email' => 'lama@example.test']);

    submitReg(['name' => 'Penyusup', 'email' => 'lama@example.test'])->assertStatus(202);

    expect(User::query()->where('normalized_email', 'lama@example.test')->value('name'))->toBe('Nama Asli')
        ->and(Registration::query()->sole()->status)->toBe('pending_verification');
});

it('membalas identik bila sudah terdaftar & terkonfirmasi, tanpa perubahan', function () {
    submitReg();
    verifyEmailOf('peserta@example.test');

    submitReg(['lab_code' => 'skill'])->assertStatus(202)->assertExactJson(['data' => ['status' => 'received']]);

    expect(Registration::query()->sole())->status->toBe('confirmed')->lab_id->toBe($this->career->id);
});

it('memakai pilihan lab terakhir selama masih pending', function () {
    submitReg(['lab_code' => 'career']);
    submitReg(['lab_code' => 'skill']);

    expect(Registration::query()->sole()->lab_id)->toBe($this->skill->id);
});

// ---------------------------------------------- /me, AC05, AC06, cancel ----

function confirmedUserSession(string $email = 'peserta@example.test', string $lab = 'career'): array
{
    submitReg(['email' => $email, 'lab_code' => $lab]);
    $res = verifyEmailOf($email);
    app('auth')->forgetGuards();
    $reg = Registration::query()->whereRelation('user', 'normalized_email', $email)->sole();

    return [$res->json('data.session.token'), $reg];
}

it('menampilkan registrasi milik sendiri saja', function () {
    [$tokenA] = confirmedUserSession('a@example.test');
    confirmedUserSession('b@example.test', 'skill');

    $rows = $this->getJson('/api/v1/me/registrations', bffHeaders($tokenA))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['program_slug' => '00', 'lab_code' => 'career', 'status' => 'confirmed'])
        ->and($rows[0]['passport_id'])->not->toBeNull();
});

it('menyembunyikan registrasi orang lain dengan 404 (AC06)', function () {
    [$tokenA] = confirmedUserSession('a@example.test');
    [, $regB] = confirmedUserSession('b@example.test', 'skill');
    app('auth')->forgetGuards();

    $this->getJson("/api/v1/me/registrations/{$regB->id}/joining-info", bffHeaders($tokenA))->assertNotFound();
    $this->postJson("/api/v1/me/registrations/{$regB->id}/cancel", [], bffHeaders($tokenA) + ['Idempotency-Key' => (string) Str::uuid()])
        ->assertNotFound();
    expect($regB->fresh()->status)->toBe('confirmed');
});

it('memberi joining info hanya untuk confirmed setelah dirilis (AC05)', function () {
    $this->program->forceFill(['joining_info' => 'https://zoom.example/j/123'])->save();
    [$tokenA, $regA] = confirmedUserSession('a@example.test');
    [$tokenB, $regB] = confirmedUserSession('b@example.test'); // waitlisted (kapasitas 1)
    expect($regB->status)->toBe('waitlisted');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$regA->id}/joining-info", bffHeaders($tokenA))
        ->assertOk()->assertJson(['data' => ['available' => false, 'joining_info' => null]]);

    $this->program->forceFill(['joining_info_released_at' => now()])->save();
    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$regA->id}/joining-info", bffHeaders($tokenA))
        ->assertOk()->assertJsonPath('data.joining_info', 'https://zoom.example/j/123');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$regB->id}/joining-info", bffHeaders($tokenB))
        ->assertStatus(403)->assertJsonPath('error.code', 'NOT_ELIGIBLE');
});

it('tidak memberi joining info setelah dibatalkan (AC05)', function () {
    $this->program->forceFill(['joining_info' => 'https://zoom.example/j/123', 'joining_info_released_at' => now()])->save();
    [$token, $reg] = confirmedUserSession();

    $this->postJson("/api/v1/me/registrations/{$reg->id}/cancel", [], bffHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$reg->id}/joining-info", bffHeaders($token))->assertStatus(403);
    expect(DB::table('passports')->where('registration_id', $reg->id)->value('status'))->toBe('closed');
});

it('mempromosikan waitlist tertua (FIFO) saat peserta confirmed membatalkan', function () {
    [$tokenA, $regA] = confirmedUserSession('a@example.test');
    [, $regB] = confirmedUserSession('b@example.test');
    $this->travel(1)->seconds();
    [, $regC] = confirmedUserSession('c@example.test');
    expect([$regB->status, $regC->status])->toBe(['waitlisted', 'waitlisted']);

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/me/registrations/{$regA->id}/cancel", [], bffHeaders($tokenA) + ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk();

    expect($regB->fresh()->status)->toBe('confirmed')
        ->and($regC->fresh()->status)->toBe('waitlisted')
        ->and(DB::table('passports')->where('registration_id', $regB->id)->exists())->toBeTrue()
        ->and(DB::table('notification_outbox')->where('template', 'registration.promoted')->where('subject_id', $regB->id)->count())->toBe(1);
});

it('tidak mempromosikan bila auto_promote dimatikan', function () {
    config(['bukajalan.registration.auto_promote_waitlist' => false]);
    [$tokenA, $regA] = confirmedUserSession('a@example.test');
    [, $regB] = confirmedUserSession('b@example.test');

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/me/registrations/{$regA->id}/cancel", [], bffHeaders($tokenA) + ['Idempotency-Key' => (string) Str::uuid()]);

    expect($regB->fresh()->status)->toBe('waitlisted');
});

it('menolak pembatalan setelah batas waktu', function () {
    [$token, $reg] = confirmedUserSession();
    $this->program->forceFill(['starts_at' => now()->subMinute()])->save(); // program sudah mulai

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/me/registrations/{$reg->id}/cancel", [], bffHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('error.code', 'STATE_CONFLICT');
});

// ---------------------------------------------------- state machine ----

it('hanya mengizinkan transisi §8.2', function (string $from, string $to, bool $ok) {
    expect(RegistrationStateMachine::can($from, $to))->toBe($ok);
})->with([
    ['pending_verification', 'confirmed', true],
    ['pending_verification', 'waitlisted', true],
    ['pending_verification', 'expired', true],
    ['pending_verification', 'cancelled', true],
    ['waitlisted', 'confirmed', true],
    ['waitlisted', 'cancelled', true],
    ['confirmed', 'cancelled', true],
    ['confirmed', 'waitlisted', false],
    ['confirmed', 'pending_verification', false],
    ['cancelled', 'confirmed', false],
    ['expired', 'confirmed', false],
    ['waitlisted', 'expired', false],
]);

it('mengubah pending lama menjadi expired dan mengizinkan daftar ulang', function () {
    submitReg();
    $this->travel(73)->hours();

    $this->artisan('registrations:expire')->assertSuccessful();
    expect(Registration::query()->sole()->status)->toBe('expired');

    submitReg()->assertStatus(202);
    expect(Registration::query()->sole()->status)->toBe('pending_verification');
});

it('mengabaikan konfirmasi ganda (idempoten)', function () {
    submitReg();
    $id = Registration::query()->value('id');
    $confirm = app(ConfirmRegistration::class);

    $confirm($id);
    $confirm($id);

    expect(DB::table('passports')->count())->toBe(1)
        ->and(DB::table('notification_outbox')->where('template', 'registration.confirmed')->count())->toBe(1);
});

it('menolak kebijakan usia selain adults_only saat boot', function () {
    config(['bukajalan.registration.age_policy' => 'all_ages']);
    (new RegistrationServiceProvider(app()))->boot();
})->throws(InvalidArgumentException::class);

it('mengarahkan verifikasi pendaftaran ke halaman status program', function () {
    submitReg();
    verifyEmailOf('peserta@example.test')->assertJsonPath('data.next_path', '/buka-jalan/00/konfirmasi');
});

it('menolak perintah demo:registration di production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('demo:registration', ['slug' => '00', 'action' => 'open'])->assertFailed();
});

it('membuka pendaftaran demo di local/testing', function () {
    $this->program->forceFill(['registration_opens_at' => null])->save();
    $this->artisan('demo:registration', ['slug' => '00', 'action' => 'open', '--capacity' => 2])->assertSuccessful();

    expect($this->program->fresh()->registrationState())->toBe('open')
        ->and(Lab::query()->where('program_id', $this->program->id)->pluck('capacity')->unique()->all())->toBe([2]);
});

// ------------------------------------- review privacy E04 (B1, P1, MINOR) ----

it('tidak mengonfirmasi registrasi kiriman pihak ketiga saat korban login biasa (B1)', function () {
    $victim = User::factory()->create(['email' => 'korban@example.test']); // akun terverifikasi
    submitReg(['email' => 'korban@example.test', 'follow_up_opt_in' => true]); // dikirim penyerang

    $login = app(TokenService::class)->issue($victim, 'login'); // korban login untuk keperluan lain
    $this->postJson('/api/v1/auth/verify-email', ['token' => $login], bffHeaders())->assertOk()
        ->assertJsonPath('data.next_path', '/buka-jalan/paspor');

    expect(Registration::query()->sole()->status)->toBe('pending_verification')
        ->and(Consent::query()->where('user_id', $victim->id)->count())->toBe(0)
        ->and(DB::table('passports')->count())->toBe(0);
});

it('tidak menghidupkan lagi opt-out follow_up lewat login (B1)', function () {
    $victim = User::factory()->create(['email' => 'korban@example.test']);
    $consents = app(ConsentService::class);
    $consents->grant($victim, 'follow_up');
    $consents->withdraw($victim, 'follow_up');

    submitReg(['email' => 'korban@example.test', 'follow_up_opt_in' => true]);
    $this->postJson('/api/v1/auth/verify-email', ['token' => app(TokenService::class)->issue($victim, 'login')], bffHeaders());

    expect($consents->hasActive($victim, 'follow_up'))->toBeFalse();
});

it('membatalkan tautan lama saat kiriman pending diubah', function () {
    submitReg(['lab_code' => 'career']);
    $user = User::query()->where('normalized_email', 'peserta@example.test')->sole();
    $first = app(TokenService::class)->issue($user, 'verify_email', Registration::query()->value('id'));

    submitReg(['lab_code' => 'skill']);
    $this->artisan('outbox:dispatch'); // email baru berisi rincian terbaru → token lama dibatalkan

    $this->postJson('/api/v1/auth/verify-email', ['token' => $first], bffHeaders())->assertStatus(422);
    expect(Registration::query()->sole()->status)->toBe('pending_verification');
});

it('menyebut rincian pendaftaran & sapaan generik di email verifikasi (B1, P1)', function () {
    submitReg(['name' => 'Nama Sembarang', 'follow_up_opt_in' => true]);
    $this->artisan('outbox:dispatch')->assertSuccessful();

    $mail = Mail::sent(AuthLinkMail::class)->sole();
    $html = $mail->render();

    expect($mail->greetingName)->toBeNull()
        ->and($html)->not->toContain('Nama Sembarang')
        ->and($html)->toContain('Buka Jalan 00')->toContain('Career Lab')->toContain('bersedia dihubungi')
        ->and($html)->toContain('pendaftaran tidak akan diproses');
});

it('menolak nama yang berisi URL, domain, atau email (P1)', function (string $name) {
    submitReg(['name' => $name])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['name']]]);
})->with(['Klik https://x.y', 'www.hadiah.example', 'admin@x.example', 'Segera transfer bank-palsu.com']);

it('mengizinkan nama wajar dengan titik dan tanda hubung', function () {
    submitReg(['name' => 'A. Rahman Al-Farisi Jr.'])->assertStatus(202);
});

it('tidak mengirim tautan verifikasi untuk registrasi yang sudah tidak pending', function () {
    submitReg();
    verifyEmailOf('peserta@example.test'); // terkonfirmasi sebelum worker mengirim email antrean

    $this->artisan('outbox:dispatch');

    expect(Mail::sent(AuthLinkMail::class))->toHaveCount(0)
        ->and(DB::table('notification_outbox')->where('template', 'auth.verify_email')->value('last_error_code'))->toBe('NO_LONGER_RELEVANT');
});

it('tidak membuka joining info sebelum waktu rilis (MINOR 1)', function () {
    $this->program->forceFill(['joining_info' => 'https://zoom.example/j/1', 'joining_info_released_at' => now()->addDay()])->save();
    [$token, $reg] = confirmedUserSession();

    $this->getJson("/api/v1/me/registrations/{$reg->id}/joining-info", bffHeaders($token))
        ->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.joining_info', null);
});

it('menolak demo:registration untuk program non-demo atau aksi tak dikenal', function () {
    $this->program->forceFill(['is_demo' => false])->save();
    $this->artisan('demo:registration', ['slug' => '00', 'action' => 'open'])->assertFailed();

    $this->program->forceFill(['is_demo' => true])->save();
    $this->artisan('demo:registration', ['slug' => '00', 'action' => 'hapus'])->assertFailed();
});

// ------------------------------------------------ review QA E04 ----

it('lingkup Idempotency-Key mencakup path konkret (PENTING-2)', function () {
    $user = User::factory()->create();
    $p2 = Program::query()->create(['product_id' => $this->program->product_id, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published', 'starts_at' => now()->addDays(10)]);
    $lab2 = Lab::query()->create(['program_id' => $p2->id, 'code' => 'career', 'title' => 'C', 'capacity' => 5, 'status' => 'open']);
    $r1 = Registration::query()->create(['user_id' => $user->id, 'program_id' => $this->program->id, 'lab_id' => $this->skill->id, 'status' => 'confirmed']);
    $r2 = Registration::query()->create(['user_id' => $user->id, 'program_id' => $p2->id, 'lab_id' => $lab2->id, 'status' => 'confirmed']);
    $h = bffHeaders(sessionFor($user)) + ['Idempotency-Key' => 'same-key-12345'];

    $this->postJson("/api/v1/me/registrations/{$r1->id}/cancel", [], $h)->assertOk();
    app('auth')->forgetGuards();
    $this->postJson("/api/v1/me/registrations/{$r2->id}/cancel", [], $h)->assertOk()->assertHeaderMissing('Idempotent-Replayed');

    expect($r2->fresh()->status)->toBe('cancelled');
});

it('tidak mengonfirmasi bila program ditutup/diarsipkan sebelum verifikasi (PENTING-3)', function (string $status) {
    submitReg();
    $this->program->forceFill(['status' => $status])->save();
    verifyEmailOf('peserta@example.test');

    expect(Registration::query()->sole()->status)->toBe('expired')
        ->and(DB::table('passports')->count())->toBe(0)
        ->and(DB::table('notification_outbox')->where('template', 'like', 'registration.%')->count())->toBe(0);
})->with(['closed', 'archived']);

it('meng-expire pending bila lab ditutup sebelum verifikasi (PENTING-3)', function () {
    submitReg();
    $this->career->forceFill(['status' => 'closed'])->save();
    verifyEmailOf('peserta@example.test');

    expect(Registration::query()->sole()->status)->toBe('expired');
});

it('kiriman ulang saat pending memperpanjang batas kedaluwarsa (MINOR 4)', function () {
    submitReg();
    $this->travel(71)->hours();
    submitReg(['lab_code' => 'skill']);
    $this->travel(2)->hours();
    $this->artisan('registrations:expire');

    expect(Registration::query()->sole()->status)->toBe('pending_verification');
});
