<?php

namespace App\Modules\Opportunity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Mitra/penyedia peluang; status verifikasi ditampilkan agar peserta bisa menilai sumber. */
class Partner extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['reviewer_id'];
}
