<?php

namespace App\Modules\Participation\Events;

/**
 * Fasilitator ter-scope mengonfirmasi aktivitas layanan peserta → sumber stempel
 * Connect (§8.3). Peserta tidak dapat memicu event ini (AC07).
 */
final readonly class AttendanceConfirmed
{
    public function __construct(
        public string $registrationId,
        public string $attendanceId,
        public string $facilitatorId,
    ) {}
}
