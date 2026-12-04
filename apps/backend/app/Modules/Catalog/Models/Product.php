<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Produk tunggal: hanya `buka-jalan` (Blueprint §2). Tidak ada registry/switching. */
class Product extends Model
{
    use HasUlids;

    public const SLUG = 'buka-jalan';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return HasMany<Program, $this> */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }
}
