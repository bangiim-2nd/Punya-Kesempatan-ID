<?php

namespace App\Modules\Participation\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Participation\Events\AttendanceConfirmed;
use App\Modules\Participation\Models\Attendance;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Fasilitator mencatat kehadiran & (opsional) mengonfirmasi aktivitas Connect (§8.3).
 *
 * - Hanya fasilitator ter-scope pada lab registrasi (atau programnya) — deny by default (AC13).
 * - Registrasi harus confirmed.
 * - Connect hanya dari status attended/completed + confirm_connect — peserta tidak
 *   pernah memanggil aksi ini (AC07). Endpoint HTTP-nya di Admin Center (E07, MFA).
 * - Diaudit; stempel diterbitkan listener AttendanceConfirmed setelah commit.
 */
final class RecordAttendance
{
    public function __construct(private AuditLogger $audit) {}

    public function __invoke(User $facilitator, string $registrationId, string $sessionKey, string $status, bool $confirmConnect = false): Attendance
    {
        if (! in_array($status, ['attended', 'completed', 'absent'], true)) {
            throw new InvalidArgumentException('Status kehadiran tidak sah.');
        }
        if (! preg_match('/^[a-z0-9_-]{1,60}$/', $sessionKey)) {
            throw new InvalidArgumentException('session_key tidak sah.');
        }

        $registration = Registration::query()->findOrFail($registrationId);
        $lab = Lab::query()->findOrFail($registration->lab_id);

        if (! $facilitator->hasRoleForLab('facilitator', $lab)) {
            throw new AuthorizationException('Bukan fasilitator untuk lab ini.');
        }

        if ($registration->status !== Registration::CONFIRMED) {
            throw ApiException::stateConflict('Kehadiran hanya untuk registrasi terkonfirmasi.');
        }

        if ($confirmConnect && ! in_array($status, ['attended', 'completed'], true)) {
            throw ApiException::stateConflict('Connect hanya dapat dikonfirmasi untuk peserta yang hadir.');
        }

        return DB::transaction(function () use ($facilitator, $registration, $sessionKey, $status, $confirmConnect) {
            $attendance = Attendance::query()->updateOrCreate(
                ['registration_id' => $registration->id, 'session_key' => $sessionKey],
                ['status' => $status, 'recorded_by' => $facilitator->id, 'recorded_at' => now()],
            );

            $this->audit->record($facilitator->id, 'attendance.recorded', 'attendance', $attendance->id, [
                'session_key' => $sessionKey, 'status' => $status, 'confirm_connect' => $confirmConnect,
            ]);

            if ($confirmConnect) {
                DB::afterCommit(fn () => event(new AttendanceConfirmed($registration->id, $attendance->id, $facilitator->id)));
            }

            return $attendance;
        });
    }
}
