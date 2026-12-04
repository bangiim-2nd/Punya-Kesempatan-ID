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
    $user = User::factory()->create(['email' => '  Peserta@Contoh.ID ']);
    expect($user->normalized_email)->toBe('peserta@contoh.id');

    User::factory()->create(['email' => 'peserta@contoh.id']);
})->throws(QueryException::class);

it('menyimpan data pengguna minimal tanpa atribut sensitif atau politik (AC16)', function () {
    $columns = Schema::getColumnListing('users');

    expect($columns)->toEqualCanonicalizing([
        'id', 'name', 'email', 'normalized_email', 'email_verified_at', 'status', 'created_at', 'updated_at',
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
