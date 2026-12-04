<?php

namespace App\Modules\FollowUp\Models;

use App\Modules\Passport\Models\Passport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Checkpoint tindak lanjut sukarela D+7/30/90 (§8.4, AC11). Dihitung dari tanggal
 * kegiatan aktual (WIB). Pengingat hanya bila consent follow_up aktif.
 *
 * @property string $id
 * @property string $passport_id
 * @property int $checkpoint_days
 * @property CarbonImmutable $due_at
 * @property string $status scheduled|responded|skipped|opted_out
 */
class FollowUp extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'checkpoint_days' => 'integer',
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Passport, $this> */
    public function passport(): BelongsTo
    {
        return $this->belongsTo(Passport::class);
    }
}
