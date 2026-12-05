<?php

namespace App\Modules\Passport\Actions;

use App\Models\User;
use App\Modules\Passport\Models\PassportStamp;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Koreksi stempel = pencabutan BERALASAN + audit, bukan menghapus jejak (§8.3).
 * Hanya program manager program terkait atau super admin. Endpoint di Admin (E07).
 */
final class RevokeStamp
{
    /** Kode alasan terstruktur (bukan free text) agar audit bebas data pribadi. */
    public const REASONS = ['issued_in_error', 'activity_not_valid', 'duplicate_account', 'participant_request'];

    public function __construct(private AuditLogger $audit) {}

    public function __invoke(User $actor, string $stampId, string $reasonCode): PassportStamp
    {
        if (! in_array($reasonCode, self::REASONS, true)) {
            throw new InvalidArgumentException('Kode alasan tidak sah.');
        }

        return DB::transaction(function () use ($actor, $stampId, $reasonCode) {
            $stamp = PassportStamp::query()->with('mission')->whereKey($stampId)->lockForUpdate()->firstOrFail();
            $programId = DB::table('passports')
                ->join('registrations', 'registrations.id', '=', 'passports.registration_id')
                ->where('passports.id', $stamp->passport_id)
                ->value('registrations.program_id');

            if (! $actor->hasRoleScoped('program_manager', 'program', $programId) && ! $actor->hasRoleScoped('super_admin', 'global')) {
                throw new AuthorizationException('Tidak berwenang mencabut stempel ini.');
            }

            if ($stamp->revoked_at !== null) {
                return $stamp;
            }

            $stamp->forceFill(['revoked_at' => now(), 'reason' => $reasonCode])->save();
            if ($stamp->mission->code === 'connect' && $stamp->source_type === 'attendance') {
                // Connect dicabut → konfirmasi pada kehadiran dibuka lagi (koreksi absent jadi mungkin).
                DB::table('attendance')->where('id', $stamp->source_id)->update(['connect_confirmed_at' => null]);
            }
            $this->audit->record($actor->id, 'stamp.revoked', 'passport_stamp', $stamp->id, [
                'mission' => $stamp->mission->code, 'reason_code' => $reasonCode,
            ]);

            return $stamp;
        });
    }
}
