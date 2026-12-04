<?php

namespace App\Modules\Passport\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Passport\Models\MissionDefinition;
use App\Modules\Passport\Models\Passport;
use App\Modules\Passport\Models\PassportStamp;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * SATU-SATUNYA jalur penerbitan stempel (§8.3, AC07). Dipanggil listener domain event
 * SETELAH commit aktivitas sumbernya — tidak ada endpoint untuk menyetel stempel bebas.
 *
 * - Idempoten: unique(passport_id, mission_definition_id); stempel aktif tidak diubah.
 * - Connect wajib `verified_by` (fasilitator) — juga dijaga CHECK constraint DB.
 * - Stempel yang pernah dicabut dapat terbit lagi HANYA dari bukti aktivitas baru;
 *   jejak pencabutan tetap di audit_logs (ADR-006, keputusan E05).
 */
final class StampIssuer
{
    public function __construct(private AuditLogger $audit) {}

    public function award(string $passportId, string $missionCode, string $sourceType, string $sourceId, ?string $verifiedBy = null): ?PassportStamp
    {
        if ($missionCode === 'connect' && $verifiedBy === null) {
            throw new InvalidArgumentException('Stempel Connect wajib dikonfirmasi fasilitator.');
        }

        $mission = $this->mission($missionCode);

        return DB::transaction(function () use ($passportId, $mission, $sourceType, $sourceId, $verifiedBy) {
            $passport = Passport::query()->whereKey($passportId)->where('status', 'active')->lockForUpdate()->first();
            if ($passport === null) {
                return null; // paspor ditutup (registrasi batal) → tidak ada stempel baru
            }

            // Satu stempel per KODE misi lintas rule_version (review QA P3).
            $existing = PassportStamp::query()
                ->where('passport_id', $passport->id)
                ->whereIn('mission_definition_id', MissionDefinition::query()
                    ->where('product_id', $mission->product_id)->where('code', $mission->code)->select('id'))
                ->lockForUpdate()
                ->first();

            $values = [
                'awarded_at' => now(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'verified_by' => $verifiedBy,
            ];

            if ($existing === null) {
                try {
                    return PassportStamp::query()->create($values + [
                        'passport_id' => $passport->id,
                        'mission_definition_id' => $mission->id,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    return PassportStamp::query()->where('passport_id', $passport->id)
                        ->where('mission_definition_id', $mission->id)->first();
                }
            }

            if ($existing->revoked_at === null) {
                return $existing; // sudah aktif → idempoten
            }

            $existing->forceFill($values + ['revoked_at' => null, 'reason' => null])->save();
            $this->audit->record($verifiedBy, 'stamp.reawarded', 'passport_stamp', $existing->id, [
                'mission' => $mission->code, 'source_type' => $sourceType,
            ]);

            return $existing;
        });
    }

    private function mission(string $code): MissionDefinition
    {
        if (! in_array($code, MissionDefinition::CODES, true)) {
            throw new InvalidArgumentException("Misi tidak dikenal: {$code}");
        }

        $productId = Product::query()->where('slug', Product::SLUG)->value('id');

        return MissionDefinition::query()
            ->where('product_id', $productId)
            ->where('code', $code)
            ->orderByDesc('rule_version')
            ->firstOrFail();
    }
}
