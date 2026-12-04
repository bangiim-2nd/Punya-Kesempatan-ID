<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Consent versioned & append-only (Blueprint §16, review privacy E01).
 * - Pemberian/versi notice baru = baris baru.
 * - Satu-satunya perubahan yang sah: mengisi `withdrawn_at` (sekali).
 * - Tidak boleh dihapus.
 *
 * @property string $purpose
 * @property string $policy_version
 * @property CarbonImmutable $granted_at
 * @property ?CarbonImmutable $withdrawn_at
 */
class Consent extends Model
{
    use HasUlids;

    public const PURPOSES = ['service', 'follow_up', 'research_aggregate'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'purpose', 'policy_version', 'granted_at'];

    protected function casts(): array
    {
        return [
            'granted_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Consent $consent) {
            $dirty = array_keys($consent->getDirty());
            if ($dirty !== ['withdrawn_at'] || $consent->getOriginal('withdrawn_at') !== null) {
                throw new LogicException('Consent bersifat append-only; hanya withdrawn_at yang boleh diisi sekali.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Consent tidak boleh dihapus.');
        });
    }

    public function isActive(): bool
    {
        return $this->withdrawn_at === null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
