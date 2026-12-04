<?php

namespace App\Modules\Passport\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Riwayat perubahan jalur — append-only; perubahan jalur tidak menghapus stempel (§8.3). */
class PathHistory extends Model
{
    use HasUlids;

    protected $table = 'path_history';

    public $timestamps = false;

    protected $fillable = ['passport_id', 'previous_path', 'new_path', 'changed_at'];

    protected function casts(): array
    {
        return ['changed_at' => 'immutable_datetime'];
    }
}
