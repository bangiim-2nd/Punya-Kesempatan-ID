<?php

namespace App\Modules\Opportunity\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peluang terkurasi (Opportunity Hub, §8.3/AC10). Wajib punya sumber (source_url).
 * Hanya `published` dan belum lewat tenggat yang dipromosikan ke peserta.
 */
class Opportunity extends Model
{
    use HasUlids;

    public const CATEGORIES = ['career', 'skill', 'business'];

    public $timestamps = false;

    protected $guarded = ['id'];

    /** `pic` (nama/kontak staf mitra) tidak pernah diserialisasi publik. */
    protected $hidden = ['pic'];

    protected function casts(): array
    {
        return [
            'deadline' => 'immutable_date',
            'last_verified_at' => 'immutable_datetime',
            'quota' => 'integer',
        ];
    }

    /** Published + tenggat belum lewat (tanggal WIB). */
    public function scopePromotable(Builder $query): void
    {
        $today = now()->setTimezone((string) config('bukajalan.display_timezone', 'Asia/Jakarta'))->toDateString();

        $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('deadline')->orWhere('deadline', '>=', $today));
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
