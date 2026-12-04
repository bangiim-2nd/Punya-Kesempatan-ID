<?php

/**
 * E05 — Digital Passport (§8.3): AC06, AC07, AC09, dan dasar AC13 untuk Connect.
 */

use App\Models\User;
use App\Modules\ActionPlan\Events\ActionPlanSaved;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Participation\Actions\RecordAttendance;
use App\Modules\Passport\Actions\RevokeStamp;
use App\Modules\Passport\Actions\StampIssuer;
use App\Modules\Passport\Models\MissionDefinition;
use App\Modules\Passport\Models\Passport;
use App\Modules\Passport\Models\PassportStamp;
use App\Modules\Registration\Models\Registration;
use App\Support\Http\ApiException;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $this->program = Program::query()->create([
        'product_id' => Product::query()->value('id'), 'slug' => '00', 'title' => 'Buka Jalan 00', 'status' => 'published',
        'starts_at' => now()->addDays(10),
    ]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career Lab', 'capacity' => 10, 'status' => 'open']);
    $this->otherLab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'skill', 'title' => 'Skill Lab', 'capacity' => 10, 'status' => 'open']);
});

/** @return array{0: User, 1: Registration, 2: Passport, 3: string} user, registrasi, paspor, token sesi */
function passportFixture(Lab $lab, string $status = 'confirmed'): array
{
    $user = User::factory()->create();
    $reg = Registration::query()->create([
        'user_id' => $user->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => $status,
    ]);
    $passport = Passport::query()->create(['registration_id' => $reg->id, 'status' => $status === 'cancelled' ? 'closed' : 'active']);

    return [$user, $reg, $passport, sessionFor($user)];
}

function putPath(string $passportId, string $token, string $path)
{
    app('auth')->forgetGuards();

    return test()->putJson("/api/v1/me/passports/{$passportId}/path", ['selected_path' => $path], bffHeaders($token));
}

function showPassport(string $passportId, string $token)
{
    app('auth')->forgetGuards();

    return test()->getJson("/api/v1/me/passports/{$passportId}", bffHeaders($token));
}

function facilitatorFor(Lab $lab): User
{
    $f = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $f->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $lab->id]);

    return $f;
}

// ------------------------------------------------------------- akses ----

it('menampilkan paspor milik sendiri dengan progres 0/3', function () {
    [, , $passport, $token] = passportFixture($this->lab);

    showPassport($passport->id, $token)->assertOk()
        ->assertJsonPath('data.progress', ['stamps' => 0, 'total' => 3, 'percent' => 0])
        ->assertJsonPath('data.selected_path', null)
        ->assertJsonPath('data.missions.0.code', 'explore')
        ->assertJsonPath('data.missions.1.claimable_by_participant', false);
});

it('menyembunyikan paspor orang lain dengan 404 (AC06)', function () {
    [, , $passportA] = passportFixture($this->lab);
    [, , , $tokenB] = passportFixture($this->lab);

    showPassport($passportA->id, $tokenB)->assertNotFound();
    putPath($passportA->id, $tokenB, 'career')->assertNotFound();
    expect($passportA->fresh()->selected_path)->toBeNull();
});

it('menyembunyikan paspor dari registrasi yang dibatalkan atau belum confirmed', function (string $status) {
    [, , $passport, $token] = passportFixture($this->lab, $status);

    showPassport($passport->id, $token)->assertNotFound();
    app('auth')->forgetGuards();
    expect($this->getJson('/api/v1/me/passports', bffHeaders($token))->json('data'))->toBe([]);
})->with(['cancelled', 'waitlisted']);

// ----------------------------------------------------------- AC07 Explore ----

it('menerbitkan Explore sekali dari pilihan jalur dan mencatat riwayat perubahan', function () {
    [, , $passport, $token] = passportFixture($this->lab);

    putPath($passport->id, $token, 'career')->assertOk()->assertJsonPath('data.progress.stamps', 1);
    putPath($passport->id, $token, 'career')->assertOk(); // sama → no-op
    putPath($passport->id, $token, 'social_project')->assertOk()
        ->assertJsonPath('data.selected_path', 'social_project')
        ->assertJsonPath('data.progress.percent', 33);

    expect(PassportStamp::query()->where('passport_id', $passport->id)->count())->toBe(1)
        ->and(DB::table('path_history')->where('passport_id', $passport->id)->orderBy('changed_at')->get(['previous_path', 'new_path'])->map(fn ($r) => [$r->previous_path, $r->new_path])->all())
        ->toBe([[null, 'career'], ['career', 'social_project']]);
});

it('menolak jalur tidak sah, termasuk kode lab "creator"', function (string $bad) {
    [, , $passport, $token] = passportFixture($this->lab);

    putPath($passport->id, $token, $bad)->assertStatus(422);
})->with(['creator', 'politik', '']);

// ----------------------------------------------------------- AC07 Connect ----

it('tidak menyediakan endpoint bagi peserta untuk klaim stempel (AC07)', function () {
    [, , $passport, $token] = passportFixture($this->lab);

    foreach (['post', 'put', 'patch'] as $method) {
        app('auth')->forgetGuards();
        $this->{$method.'Json'}("/api/v1/me/passports/{$passport->id}/stamps", ['mission' => 'connect'], bffHeaders($token))
            ->assertStatus(in_array($method, ['post', 'put', 'patch']) ? 404 : 405);
    }
    expect(PassportStamp::query()->count())->toBe(0);
});

it('menerbitkan Connect hanya dari konfirmasi fasilitator ter-scope, tanpa butuh Explore', function () {
    [, $reg, $passport, $token] = passportFixture($this->lab);
    $facilitator = facilitatorFor($this->lab);

    app(RecordAttendance::class)($facilitator, $reg->id, 'online-lab-00', 'attended', confirmConnect: true);

    $connect = PassportStamp::query()->with('mission')->sole();
    expect($connect->mission->code)->toBe('connect')
        ->and($connect->verified_by)->toBe($facilitator->id)
        ->and($connect->source_type)->toBe('attendance');
    showPassport($passport->id, $token)->assertJsonPath('data.progress.stamps', 1)->assertJsonPath('data.missions.1.awarded', true);
    expect(DB::table('audit_logs')->where('action', 'attendance.recorded')->count())->toBe(1);
});

it('menolak pencatatan kehadiran oleh bukan fasilitator atau fasilitator lab lain (AC13)', function (string $who) {
    [$participant, $reg] = passportFixture($this->lab);
    $actor = $who === 'peserta' ? $participant : facilitatorFor($this->otherLab);

    app(RecordAttendance::class)($actor, $reg->id, 'online-lab-00', 'attended', confirmConnect: true);
})->with(['peserta', 'fasilitator lab lain'])->throws(AuthorizationException::class);

it('tidak menerbitkan Connect bila hanya dicatat hadir tanpa konfirmasi atau absen', function () {
    [, $reg] = passportFixture($this->lab);
    $facilitator = facilitatorFor($this->lab);

    app(RecordAttendance::class)($facilitator, $reg->id, 'online-lab-00', 'attended');
    expect(PassportStamp::query()->count())->toBe(0);

    expect(fn () => app(RecordAttendance::class)($facilitator, $reg->id, 'online-lab-00', 'absent', confirmConnect: true))
        ->toThrow(ApiException::class);
});

it('menolak Connect tanpa verified_by di level penerbit dan DB', function () {
    [, , $passport] = passportFixture($this->lab);

    expect(fn () => app(StampIssuer::class)->award($passport->id, 'connect', 'attendance', (string) Str::ulid()))
        ->toThrow(InvalidArgumentException::class);
});

// ------------------------------------------------------------- AC07 Start ----

it('menerbitkan Start dari rencana valid tanpa menunggu Explore/Connect', function () {
    [, , $passport, $token] = passportFixture($this->lab);

    event(new ActionPlanSaved($passport->id, (string) Str::ulid()));

    showPassport($passport->id, $token)->assertJsonPath('data.missions.2.awarded', true)->assertJsonPath('data.progress.percent', 33);
});

// ------------------------------------------------------------------ AC09 ----

it('menghitung progres 0/33/67/100 dan bertahan setelah reload (AC09)', function () {
    [, $reg, $passport, $token] = passportFixture($this->lab);

    showPassport($passport->id, $token)->assertJsonPath('data.progress.percent', 0);
    putPath($passport->id, $token, 'skill');
    showPassport($passport->id, $token)->assertJsonPath('data.progress.percent', 33);
    app(RecordAttendance::class)(facilitatorFor($this->lab), $reg->id, 's1', 'completed', confirmConnect: true);
    showPassport($passport->id, $token)->assertJsonPath('data.progress.percent', 67);
    event(new ActionPlanSaved($passport->id, (string) Str::ulid()));
    showPassport($passport->id, $token)->assertJsonPath('data.progress', ['stamps' => 3, 'total' => 3, 'percent' => 100]);
    showPassport($passport->id, $token)->assertJsonPath('data.progress.percent', 100); // "reload"
});

it('mengurangi progres saat stempel dicabut beralasan dan mencatat audit', function () {
    [, , $passport, $token] = passportFixture($this->lab);
    putPath($passport->id, $token, 'career');
    $manager = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $manager->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);

    app(RevokeStamp::class)($manager, PassportStamp::query()->value('id'), 'issued_in_error');

    showPassport($passport->id, $token)->assertJsonPath('data.progress.stamps', 0);
    expect(DB::table('audit_logs')->where('action', 'stamp.revoked')->count())->toBe(1)
        ->and(PassportStamp::query()->sole()->reason)->toBe('issued_in_error');

    // Bukti aktivitas baru → stempel dapat terbit lagi; jejak pencabutan tetap di audit.
    putPath($passport->id, $token, 'skill');
    showPassport($passport->id, $token)->assertJsonPath('data.progress.stamps', 1);
    expect(DB::table('audit_logs')->where('action', 'stamp.reawarded')->count())->toBe(1);
});

it('menolak pencabutan oleh pihak tanpa wewenang', function () {
    [, , $passport, $token] = passportFixture($this->lab);
    putPath($passport->id, $token, 'career');

    app(RevokeStamp::class)(facilitatorFor($this->lab), PassportStamp::query()->value('id'), 'issued_in_error');
})->throws(AuthorizationException::class);

it('tidak menerbitkan stempel untuk paspor yang sudah ditutup', function () {
    [, , $passport] = passportFixture($this->lab, 'cancelled');

    expect(app(StampIssuer::class)->award($passport->id, 'explore', 'path_selection', (string) Str::ulid()))->toBeNull();
});

it('tidak menyediakan peringkat atau data peserta lain di respons paspor', function () {
    [, , $passport, $token] = passportFixture($this->lab);

    $json = json_encode(showPassport($passport->id, $token)->json());
    expect($json)->not->toContain('rank')->not->toContain('leaderboard')->not->toContain('email'); // bj-guardrail-ignore: test memastikan TIDAK ada ranking
});

it('tetap menghitung stempel saat rule_version baru ditambahkan (review QA P3)', function () {
    MissionDefinition::query()->create([
        'product_id' => Product::query()->value('id'), 'code' => 'explore', 'stamp_label' => 'Explorer', 'rule_version' => 2,
    ]);
    [, , $passport, $token] = passportFixture($this->lab);

    putPath($passport->id, $token, 'career');
    putPath($passport->id, $token, 'skill');

    showPassport($passport->id, $token)->assertJsonPath('data.progress.stamps', 1)->assertJsonPath('data.missions.0.awarded', true);
    expect(collect(showPassport($passport->id, $token)->json('data.missions'))->pluck('code')->all())->toBe(['explore', 'connect', 'start'])
        ->and(PassportStamp::query()->where('passport_id', $passport->id)->count())->toBe(1);
});

it('menyembunyikan daftar misi paspor orang lain (AC06)', function () {
    [, , $passportA] = passportFixture($this->lab);
    [, , , $tokenB] = passportFixture($this->lab);
    app('auth')->forgetGuards();

    $this->getJson("/api/v1/me/passports/{$passportA->id}/missions", bffHeaders($tokenB))->assertNotFound();
});
