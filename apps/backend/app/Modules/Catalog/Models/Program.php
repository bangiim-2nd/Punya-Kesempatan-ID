<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $slug
 * @property string $status
 * @property ?Carbon $registration_opens_at
 * @property ?Carbon $registration_closes_at
 */
class Program extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    /**
     * Joining info (link Zoom) TIDAK PERNAH ikut serialisasi umum; hanya endpoint
     * owner+confirmed (E04) yang membacanya secara eksplisit.
     */
    protected $hidden = ['joining_info', 'joining_info_released_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'registration_opens_at' => 'immutable_datetime',
            'registration_closes_at' => 'immutable_datetime',
            'joining_info' => 'encrypted',
            'joining_info_released_at' => 'immutable_datetime',
            'is_demo' => 'boolean',
        ];
    }

    /** Hanya program yang dipublikasikan untuk produk Buka Jalan (AC01). */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->where('status', 'published')
            ->whereHas('product', fn (Builder $q) => $q->where('slug', Product::SLUG)->where('status', 'active'));
    }

    /** Status pendaftaran untuk tampilan publik — tidak membocorkan kuota. */
    public function registrationState(): string
    {
        $now = now();

        if ($this->status !== 'published' || $this->registration_opens_at === null || $this->registration_opens_at->isAfter($now)) {
            return 'not_open';
        }

        if ($this->registration_closes_at !== null && $this->registration_closes_at->isBefore($now)) {
            return 'closed';
        }

        return 'open';
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<Lab, $this> */
    public function labs(): HasMany
    {
        return $this->hasMany(Lab::class);
    }

    /** @return HasMany<AgendaItem, $this> */
    public function agendaItems(): HasMany
    {
        return $this->hasMany(AgendaItem::class);
    }
}
