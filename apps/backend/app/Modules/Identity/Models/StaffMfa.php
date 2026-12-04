<?php

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * MFA TOTP staf. Secret terenkripsi; aktif setelah confirmed_at terisi.
 *
 * @property string $user_id
 * @property string $secret
 * @property ?CarbonImmutable $confirmed_at
 * @property ?int $last_used_step
 */
class StaffMfa extends Model
{
    use HasUlids;

    protected $table = 'staff_mfa';

    protected $fillable = ['user_id', 'secret'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'confirmed_at' => 'immutable_datetime',
            'last_used_step' => 'integer',
        ];
    }
}
