<?php

/** TOTP RFC 6238 — vektor uji Appendix B (SHA1, secret "12345678901234567890"). */

use App\Modules\Identity\Support\Totp;

it('cocok dengan vektor uji RFC 6238 (6 digit)', function (int $time, string $expected) {
    $secret = Totp::base32Encode('12345678901234567890');

    expect(Totp::code($secret, Totp::step($time)))->toBe($expected);
})->with([
    [59, '287082'],
    [1111111109, '081804'],
    [1111111111, '050471'],
    [1234567890, '005924'],
    [2000000000, '279037'],
]);

it('menerima toleransi ±1 langkah dan menolak replay', function () {
    $secret = Totp::generateSecret();
    $t = 1_800_000_000;
    $code = Totp::code($secret, Totp::step($t));

    $step = Totp::verify($secret, $code, null, $t + 30);
    expect($step)->toBe(Totp::step($t))
        ->and(Totp::verify($secret, $code, $step, $t + 30))->toBeNull() // dipakai ulang
        ->and(Totp::verify($secret, '000000', null, $t))->toBeNull()
        ->and(Totp::verify($secret, $code, null, $t + 120))->toBeNull(); // terlalu lama
});

it('round-trip base32', function () {
    $bytes = random_bytes(20);
    expect(Totp::base32Decode(Totp::base32Encode($bytes)))->toBe($bytes);
});
