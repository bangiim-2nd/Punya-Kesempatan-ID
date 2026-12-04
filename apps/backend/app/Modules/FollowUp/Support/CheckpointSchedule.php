<?php

namespace App\Modules\FollowUp\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Jadwal follow-up D+7/30/90 (Blueprint §8.4, AC11).
 * Dihitung dari TANGGAL kegiatan aktual di zona tampilan (Asia/Jakarta),
 * bukan dari tanggal UTC — kegiatan pagi WIB tidak bergeser ke hari sebelumnya.
 */
final class CheckpointSchedule
{
    /** @return array<int, string> [checkpoint_days => 'Y-m-d' lokal] */
    public static function dates(DateTimeInterface $activityAt): array
    {
        $tz = config('bukajalan.display_timezone', 'Asia/Jakarta');
        $day = CarbonImmutable::instance($activityAt)->setTimezone($tz)->startOfDay();

        $out = [];
        foreach (config('bukajalan.follow_up.checkpoint_days', [7, 30, 90]) as $days) {
            $out[(int) $days] = $day->addDays((int) $days)->toDateString();
        }

        return $out;
    }
}
