<?php

/**
 * E08-b — `e2e:prepare` hanya untuk local/testing: tidak pernah membuat staf ber-kredensial
 * yang diketahui publik di staging/production.
 */

use App\Models\User;
use Database\Seeders\BukaJalanSeeder;
use Database\Seeders\DemoProgramSeeder;
use Illuminate\Support\Facades\DB;

it('ditolak di production dan staging', function (string $env) {
    app()->detectEnvironment(fn () => $env);
    $this->artisan('e2e:prepare')->assertFailed();
    app()->detectEnvironment(fn () => 'testing');

    expect(User::query()->where('email', 'like', 'e2e.%@example.test')->count())->toBe(0);
})->with(['production', 'staging']);

it('menyiapkan program demo 00 dan staf uji ber-MFA di testing', function () {
    $this->seed([BukaJalanSeeder::class, DemoProgramSeeder::class]);
    $this->artisan('e2e:prepare')->assertSuccessful();

    expect(User::query()->where('email', 'like', 'e2e.%@example.test')->count())->toBe(3)
        ->and(DB::table('staff_mfa')->whereNotNull('confirmed_at')->count())->toBe(3);
});
