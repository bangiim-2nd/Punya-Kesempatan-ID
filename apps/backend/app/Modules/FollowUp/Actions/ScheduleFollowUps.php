<?php

namespace App\Modules\FollowUp\Actions;

use App\Models\User;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\FollowUp\Support\CheckpointSchedule;
use App\Modules\Identity\Services\ConsentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jadwalkan/selaraskan checkpoint D+7/30/90 untuk semua paspor aktif (AC11).
 * - Tanggal dari `programs.starts_at` (tanggal kegiatan aktual) di zona WIB — tidak
 *   hard-code tanggal demo. Bila jadwal program berubah, checkpoint `scheduled` ikut digeser.
 * - Jatuh tempo pukul 09.00 WIB pada tanggal checkpoint.
 * - Peserta yang memberi lagi consent follow_up: checkpoint `opted_out` yang belum lewat
 *   dibuka kembali.
 * Idempoten (unique passport_id + checkpoint_days); dijalankan scheduler.
 */
final class ScheduleFollowUps
{
    public function __construct(private ConsentService $consents) {}

    /** @return int jumlah baris dibuat/diubah */
    public function __invoke(): int
    {
        $changed = 0;
        $tz = (string) config('bukajalan.display_timezone', 'Asia/Jakarta');

        $rows = DB::table('passports')
            ->join('registrations', 'registrations.id', '=', 'passports.registration_id')
            ->join('programs', 'programs.id', '=', 'registrations.program_id')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->where('passports.status', 'active')
            ->where('registrations.status', 'confirmed')
            ->whereNotNull('programs.starts_at')
            ->get(['passports.id as passport_id', 'programs.starts_at', 'users.id as user_id']);

        foreach ($rows as $row) {
            $user = User::query()->find($row->user_id);
            $optedIn = $user !== null && $this->consents->hasActive($user, 'follow_up'); // satu sumber aturan consent

            foreach (CheckpointSchedule::dates(CarbonImmutable::parse($row->starts_at, 'UTC')) as $days => $date) {
                $dueAt = CarbonImmutable::parse("{$date} 09:00", $tz)->utc();
                $existing = FollowUp::query()->where('passport_id', $row->passport_id)->where('checkpoint_days', $days)->first();

                if ($existing === null) {
                    FollowUp::query()->create([
                        'passport_id' => $row->passport_id,
                        'checkpoint_days' => $days,
                        'due_at' => $dueAt,
                        'status' => $optedIn ? 'scheduled' : 'opted_out',
                    ]);
                    $changed++;

                    continue;
                }

                $updates = [];
                // Checkpoint yang belum ditanggapi ikut digeser bila jadwal berubah (QA M1).
                if (in_array($existing->status, ['scheduled', 'opted_out'], true) && ! $existing->due_at->equalTo($dueAt)) {
                    $updates['due_at'] = $dueAt;
                }
                if ($existing->status === 'opted_out' && $optedIn && $dueAt->isFuture()) {
                    $updates += ['status' => 'scheduled', 'due_at' => $dueAt];
                }
                if ($updates !== []) {
                    $existing->forceFill($updates)->save();
                    $changed++;
                }
            }
        }

        return $changed;
    }
}
