<?php

namespace App\Modules\ActionPlan\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Laporan kemajuan peserta (self-report). `reported_status` TIDAK PERNAH 'verified' (AC08).
 *
 * @property string $id
 * @property string $action_plan_id
 * @property string $reporter_id
 * @property string $reported_status in_progress|blocked|self_reported_done
 * @property ?string $note
 * @property CarbonImmutable $submitted_at
 */
class ProgressUpdate extends Model
{
    use HasUlids;

    public const REPORTABLE = ['in_progress', 'blocked', 'self_reported_done'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ActionPlan, $this> */
    public function actionPlan(): BelongsTo
    {
        return $this->belongsTo(ActionPlan::class);
    }

    /** @return HasMany<Verification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class);
    }
}
