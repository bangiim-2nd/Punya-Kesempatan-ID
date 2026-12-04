<?php

namespace App\Modules\ActionPlan\Models;

use App\Modules\Passport\Models\Passport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Personal Action Plan / My Next Step (§8.4). Versioned: revisi = baris baru
 * (`supersedes_id`), versi lama `superseded`. Satu versi aktif per paspor (DB unique).
 * Verifikasi melekat pada progress_updates milik versi tertentu → tidak diwarisi.
 *
 * @property string $id
 * @property string $passport_id
 * @property int $version
 * @property string $goal
 * @property ?string $barrier
 * @property string $action
 * @property ?CarbonImmutable $due_date
 * @property ?string $support_needed
 * @property string $status active|superseded
 * @property string $progress_status
 * @property ?string $supersedes_id
 */
class ActionPlan extends Model
{
    use HasUlids;

    public const PROGRESS = ['not_started', 'in_progress', 'blocked', 'self_reported_done', 'verified', 'needs_revision'];

    protected $guarded = ['id', 'active_marker'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'due_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Passport, $this> */
    public function passport(): BelongsTo
    {
        return $this->belongsTo(Passport::class);
    }

    /** @return HasMany<ProgressUpdate, $this> */
    public function progressUpdates(): HasMany
    {
        return $this->hasMany(ProgressUpdate::class);
    }
}
