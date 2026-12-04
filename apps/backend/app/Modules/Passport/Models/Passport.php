<?php

namespace App\Modules\Passport\Models;

use App\Modules\Registration\Models\Registration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu paspor per registrasi (ADR-004). Dibuat saat registrasi terkonfirmasi (E04).
 * Paspor adalah alat pencatatan perjalanan — bukan syarat layanan, bukan bukti kompetensi,
 * tanpa peringkat antar peserta (§2, §8.3).
 *
 * @property string $id
 * @property string $registration_id
 * @property ?string $selected_path
 * @property ?CarbonImmutable $path_updated_at
 * @property string $status
 */
class Passport extends Model
{
    use HasUlids;

    protected $fillable = ['registration_id', 'status'];

    protected function casts(): array
    {
        return ['path_updated_at' => 'immutable_datetime'];
    }

    /**
     * Paspor yang boleh diakses pemiliknya: milik user, registrasi confirmed,
     * paspor active (AC06; review QA E04 untuk E05).
     */
    public function scopeAccessibleBy(Builder $query, string $userId): void
    {
        $query->where('status', 'active')
            ->whereHas('registration', fn (Builder $q) => $q
                ->where('user_id', $userId)
                ->where('status', Registration::CONFIRMED));
    }

    /** @return BelongsTo<Registration, $this> */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    /** @return HasMany<PassportStamp, $this> */
    public function stamps(): HasMany
    {
        return $this->hasMany(PassportStamp::class);
    }

    /** @return HasMany<PathHistory, $this> */
    public function pathHistory(): HasMany
    {
        return $this->hasMany(PathHistory::class);
    }
}
