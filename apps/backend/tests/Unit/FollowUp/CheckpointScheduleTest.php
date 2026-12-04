<?php

/** AC11 — follow-up D+7/30/90 dihitung dari tanggal kegiatan, timezone Asia/Jakarta. */

use App\Modules\FollowUp\Support\CheckpointSchedule;
use Carbon\CarbonImmutable;

it('menghitung D+7/30/90 dari tanggal kegiatan WIB (19 Des 2026)', function () {
    $start = CarbonImmutable::parse('2026-12-19 19:30', 'Asia/Jakarta')->utc();

    expect(CheckpointSchedule::dates($start))->toBe([7 => '2026-12-26', 30 => '2027-01-18', 90 => '2027-03-19']);
});

it('tidak bergeser hari untuk kegiatan pagi WIB yang di UTC masih tanggal sebelumnya', function () {
    $start = CarbonImmutable::parse('2026-12-19 05:00', 'Asia/Jakarta')->utc(); // 2026-12-18 22:00Z

    expect(CheckpointSchedule::dates($start))->toBe([7 => '2026-12-26', 30 => '2027-01-18', 90 => '2027-03-19']);
});
