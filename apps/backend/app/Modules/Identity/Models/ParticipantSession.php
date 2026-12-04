<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sesi opaque peserta (ADR-003). Token asli hanya dipegang BFF di cookie
 * HttpOnly `bj_sid`; di DB hanya sha256-nya.
 *
 * @property string $user_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $last_seen_at
 * @property ?CarbonImmutable $revoked_at
 */
class ParticipantSession extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = ['user_id', 'token_hash', 'created_at', 'last_seen_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
