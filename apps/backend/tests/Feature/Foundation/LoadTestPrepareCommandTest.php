<?php

/**
 * E08-d — `loadtest:prepare`: peserta fiktif + sesi BFF untuk k6 (local/staging saja).
 */

use Database\Seeders\BukaJalanSeeder;
use Database\Seeders\DemoProgramSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

it('ditolak di production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('loadtest:prepare', ['count' => 2])->assertFailed();
    app()->detectEnvironment(fn () => 'testing');

    expect(DB::table('users')->where('email', 'like', 'loadtest.%')->count())->toBe(0);
});

it('menyiapkan peserta terkonfirmasi + sesi ke berkas privat, idempoten, dan dapat dicabut', function () {
    $this->seed([BukaJalanSeeder::class, DemoProgramSeeder::class]);
    $out = storage_path('framework/testing/lt-'.bin2hex(random_bytes(3)).'.csv');

    $this->artisan('loadtest:prepare', ['count' => 3, '--output' => $out])->assertSuccessful();
    $this->artisan('loadtest:prepare', ['count' => 3, '--output' => $out])->assertSuccessful(); // ulang: tidak menggandakan

    $lines = array_slice(explode("\n", trim(File::get($out))), 1);
    expect($lines)->toHaveCount(3)
        ->and(DB::table('users')->where('email', 'like', 'loadtest.%@example.test')->count())->toBe(3)
        ->and(DB::table('registrations')->where('status', 'confirmed')->count())->toBe(3)
        ->and(DB::table('passports')->count())->toBe(3);

    [$token] = explode(',', $lines[0]);
    $this->getJson('/api/v1/me', bffHeaders($token))->assertOk();

    $this->artisan('loadtest:prepare', ['--revoke' => true])->assertSuccessful();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', bffHeaders($token))->assertUnauthorized();
    File::delete($out);
});
