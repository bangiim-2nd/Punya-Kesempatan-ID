<?php

namespace App\Modules\Passport\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stempel paspor. Diterbitkan HANYA oleh StampIssuer dari event aktivitas tervalidasi
 * (bukan endpoint bebas). Koreksi = revoke beralasan + audit (§8.3, AC07).
 *
 * @property string $id
 * @property string $passport_id
 * @property string $mission_definition_id
 * @property CarbonImmutable $awarded_at
 * @property string $source_type
 * @property string $source_id
 * @property ?string $verified_by
 * @property ?CarbonImmutable $revoked_at
 * @property ?string $reason
 */
class PassportStamp extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'awarded_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<MissionDefinition, $this> */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(MissionDefinition::class, 'mission_definition_id');
    }
}
