<?php

namespace App\Modules\Registration\Models;

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Passport\Models\Passport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Registrasi satu peserta pada satu program (unique user+program, AC03).
 * Status hanya berubah lewat RegistrationStateMachine (Blueprint §8.2).
 *
 * @property string $id
 * @property string $user_id
 * @property string $program_id
 * @property string $lab_id
 * @property string $status
 * @property ?string $consent_policy_version
 * @property bool $follow_up_opt_in
 * @property ?CarbonImmutable $age_attested_at
 * @property ?CarbonImmutable $confirmed_at
 * @property ?CarbonImmutable $waitlisted_at
 * @property ?CarbonImmutable $cancelled_at
 */
class Registration extends Model
{
    use HasUlids;

    public const PENDING = 'pending_verification';

    public const CONFIRMED = 'confirmed';

    public const WAITLISTED = 'waitlisted';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id', 'program_id', 'lab_id', 'status',
        'consent_policy_version', 'follow_up_opt_in', 'age_attested_at',
    ];

    protected function casts(): array
    {
        return [
            'follow_up_opt_in' => 'boolean',
            'age_attested_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'waitlisted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return BelongsTo<Lab, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    /** @return HasOne<Passport, $this> */
    public function passport(): HasOne
    {
        return $this->hasOne(Passport::class);
    }
}
