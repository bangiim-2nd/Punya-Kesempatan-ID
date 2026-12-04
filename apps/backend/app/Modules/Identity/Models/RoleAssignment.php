<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan role ter-scope (Blueprint §9). Kombinasi role × scope dijaga CHECK
 * constraint (ADR-009). Perubahan role wajib diaudit (dikerjakan bersama Admin E07).
 */
class RoleAssignment extends Model
{
    use HasUlids;

    public const ROLES = ['facilitator', 'follow_up_officer', 'program_manager', 'content_editor', 'super_admin', 'research_viewer'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'role', 'scope_type', 'scope_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
