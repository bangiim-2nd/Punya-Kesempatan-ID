<?php

/**
 * E01 Foundation — memastikan skema §10 dan seed referensi menjaga invarian
 * yang diandalkan epic berikutnya (AC03, AC07, AC11, AC16).
 */

use App\Models\User;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
});

it('berjalan di MySQL 8, bukan SQLite', function () {
    expect(DB::getDriverName())->toBe('mysql')
        ->and(DB::selectOne('select version() as v')->v)->toStartWith('8.');
});

it('hanya punya satu produk: buka-jalan, dan seeder idempoten', function () {
    $this->seed(BukaJalanSeeder::class); // jalankan ulang

    expect(DB::table('products')->pluck('slug')->all())->toBe(['buka-jalan'])
        ->and(DB::table('mission_definitions')->pluck('stamp_label', 'code')->all())
        ->toEqualCanonicalizing(['explore' => 'Explorer', 'connect' => 'Connector', 'start' => 'Starter'])
        ->and(DB::table('mission_definitions')->count())->toBe(3);
});

it('memakai ULID valid untuk seed referensi', function () {
    DB::table('products')->pluck('id')
        ->merge(DB::table('mission_definitions')->pluck('id'))
        ->each(fn ($id) => expect(Str::isUlid($id))->toBeTrue());
});

it('menormalkan email dan menolak duplikat akun', function () {
    $user = User::factory()->create(['email' => '  Peserta@Example.TEST ']);
    expect($user->normalized_email)->toBe('peserta@example.test');

    User::factory()->create(['email' => 'peserta@example.test']);
})->throws(QueryException::class);

it('menyimpan data pengguna minimal tanpa atribut sensitif atau politik (AC16)', function () {
    $columns = Schema::getColumnListing('users');

    // `password`: kredensial nullable khusus BJ_LOGIN_METHOD=password (ADR-003), bukan atribut pribadi.
    // Kolom baru di sini WAJIB lewat review privacy — test ini sengaja kaku.
    expect($columns)->toEqualCanonicalizing([
        'id', 'name', 'email', 'normalized_email', 'email_verified_at', 'password', 'status', 'created_at', 'updated_at',
    ]);
});

function makeLabFixture(int $capacity = 1): array
{
    $productId = DB::table('products')->where('slug', 'buka-jalan')->value('id');
    $programId = (string) Str::ulid();
    $labId = (string) Str::ulid();

    DB::table('programs')->insert(['id' => $programId, 'product_id' => $productId, 'slug' => '00', 'title' => 'Buka Jalan 00']);
    DB::table('labs')->insert(['id' => $labId, 'program_id' => $programId, 'code' => 'career', 'title' => 'Career Lab', 'capacity' => $capacity]);

    return [$programId, $labId];
}

function insertRegistration(string $userId, string $programId, string $labId): string
{
    $id = (string) Str::ulid();
    DB::table('registrations')->insert([
        'id' => $id, 'user_id' => $userId, 'program_id' => $programId, 'lab_id' => $labId,
        'status' => 'pending_verification',
    ]);

    return $id;
}

it('menolak registrasi ganda untuk user/program yang sama (AC03)', function () {
    [$programId, $labId] = makeLabFixture();
    $user = User::factory()->create();

    insertRegistration($user->id, $programId, $labId);
    insertRegistration($user->id, $programId, $labId);
})->throws(QueryException::class);

it('menolak lab yang bukan milik program registrasi (composite FK)', function () {
    [, $labId] = makeLabFixture();
    $user = User::factory()->create();

    insertRegistration($user->id, (string) Str::ulid(), $labId);
})->throws(QueryException::class);

it('menerbitkan stempel per misi paling banyak sekali per paspor (AC07)', function () {
    [$programId, $labId] = makeLabFixture();
    $regId = insertRegistration(User::factory()->create()->id, $programId, $labId);
    $passportId = (string) Str::ulid();
    DB::table('passports')->insert(['id' => $passportId, 'registration_id' => $regId]);
    $explore = DB::table('mission_definitions')->where('code', 'explore')->value('id');

    $stamp = fn () => DB::table('passport_stamps')->insert([
        'id' => (string) Str::ulid(), 'passport_id' => $passportId, 'mission_definition_id' => $explore,
        'awarded_at' => now(), 'source_type' => 'path_selection', 'source_id' => $passportId,
    ]);

    $stamp();
    $stamp();
})->throws(QueryException::class);

it('hanya menerima checkpoint follow-up D+7/30/90 (AC11)', function () {
    [$programId, $labId] = makeLabFixture();
    $regId = insertRegistration(User::factory()->create()->id, $programId, $labId);
    $passportId = (string) Str::ulid();
    DB::table('passports')->insert(['id' => $passportId, 'registration_id' => $regId]);

    DB::table('follow_ups')->insert([
        'id' => (string) Str::ulid(), 'passport_id' => $passportId, 'checkpoint_days' => 14, 'due_at' => now(),
    ]);
})->throws(QueryException::class);

/*
| Pengerasan constraint hasil review QA/privacy E01 (migration harden_domain_constraints).
*/

function makePassportFixture(): array
{
    [$programId, $labId] = makeLabFixture();
    $regId = insertRegistration(User::factory()->create()->id, $programId, $labId);
    $passportId = (string) Str::ulid();
    DB::table('passports')->insert(['id' => $passportId, 'registration_id' => $regId]);

    return [$passportId, $regId, $programId, $labId];
}

it('memakai sesi MySQL UTC (AC11, AC12)', function () {
    expect(DB::selectOne('select @@session.time_zone as tz')->tz)->toBe('+00:00');
});

it('menyimpan verifications.verified_at dengan presisi mikrodetik (AC12)', function () {
    $precision = DB::selectOne("select DATETIME_PRECISION as p from information_schema.COLUMNS
        where TABLE_SCHEMA = database() and TABLE_NAME = 'verifications' and COLUMN_NAME = 'verified_at'")->p;

    expect((int) $precision)->toBe(6);
});

it('menolak dua action plan aktif pada satu paspor, tetapi mengizinkan versi superseded (AC08)', function () {
    [$passportId] = makePassportFixture();
    $plan = fn (int $v, string $status) => DB::table('action_plans')->insert([
        'id' => (string) Str::ulid(), 'passport_id' => $passportId, 'version' => $v,
        'goal' => 'g', 'action' => 'a', 'status' => $status,
    ]);

    $plan(1, 'superseded');
    $plan(2, 'superseded');
    $plan(3, 'active');
    $plan(4, 'active');
})->throws(QueryException::class, 'uq_plan_single_active');

it('menolak role ber-scope program/lab tanpa scope_id (AC13)', function () {
    DB::table('role_assignments')->insert([
        'id' => (string) Str::ulid(), 'user_id' => User::factory()->create()->id,
        'role' => 'follow_up_officer', 'scope_type' => 'program', 'scope_id' => null,
    ]);
})->throws(QueryException::class);

it('menolak role global ganda untuk user yang sama (AC13)', function () {
    $userId = User::factory()->create()->id;
    $row = fn () => DB::table('role_assignments')->insert([
        'id' => (string) Str::ulid(), 'user_id' => $userId,
        'role' => 'super_admin', 'scope_type' => 'global', 'scope_id' => null,
    ]);

    $row();
    $row();
})->throws(QueryException::class);

it('menolak fasilitator ber-scope global (AC13)', function () {
    DB::table('role_assignments')->insert([
        'id' => (string) Str::ulid(), 'user_id' => User::factory()->create()->id,
        'role' => 'facilitator', 'scope_type' => 'global', 'scope_id' => null,
    ]);
})->throws(QueryException::class);

it('menerima fasilitator ber-scope lab', function () {
    [, , , $labId] = makePassportFixture();
    DB::table('role_assignments')->insert([
        'id' => (string) Str::ulid(), 'user_id' => User::factory()->create()->id,
        'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $labId,
    ]);

    expect(DB::table('role_assignments')->where('scope_key', $labId)->count())->toBe(1);
});

it('menolak stempel dari attendance tanpa verified_by fasilitator (AC07)', function () {
    [$passportId, $regId] = makePassportFixture();
    DB::table('passport_stamps')->insert([
        'id' => (string) Str::ulid(), 'passport_id' => $passportId,
        'mission_definition_id' => DB::table('mission_definitions')->where('code', 'connect')->value('id'),
        'awarded_at' => now(), 'source_type' => 'attendance', 'source_id' => $regId,
    ]);
})->throws(QueryException::class);
