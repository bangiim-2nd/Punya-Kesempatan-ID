<?php

namespace App\Models;

use App\Modules\Catalog\Models\Lab;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\RoleAssignment;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Pengguna (peserta & staf). Data minimal: nama + email (Blueprint §16).
 * Tetap di App\Models untuk kompatibilitas auth provider Laravel; logika
 * identitas (verifikasi, consent, RBAC) berada di App\Modules\Identity.
 *
 * `password` hanya terisi bila BJ_LOGIN_METHOD=password (ADR-003) dan tidak
 * pernah ikut serialisasi.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $normalized_email
 * @property string $status
 * @property ?string $password
 */
#[Fillable(['name', 'email', 'normalized_email'])]
#[Hidden(['password', 'normalized_email'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlids, Notifiable;

    /** Normalisasi email untuk keunikan (trim + lowercase). */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('email')) {
                $user->normalized_email = self::normalizeEmail($user->email);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Tidak ada "remember me" — sesi dikelola participant_sessions/BFF. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** @return HasMany<RoleAssignment, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /**
     * RBAC ter-scope (Blueprint §9). Deny by default: hanya true bila ada baris
     * role_assignments yang PERSIS cocok. Super Admin tidak otomatis lolos.
     */
    public function hasRoleScoped(string $role, string $scopeType, ?string $scopeId = null): bool
    {
        if ($scopeType !== 'global' && $scopeId === null) {
            return false;
        }

        return $this->roleAssignments()
            ->where('role', $role)
            ->where('scope_type', $scopeType)
            ->where('scope_key', $scopeId ?? '*')
            ->exists();
    }

    /**
     * Role yang berlaku untuk sebuah lab: assignment pada lab itu, atau pada
     * program induknya bila role tersebut boleh ber-scope program.
     *
     * Menerima model Lab — program induk SELALU diambil dari DB, tidak pernah dari
     * input pemanggil (review E03: mencegah lintas-program lewat program_id palsu).
     */
    public function hasRoleForLab(string $role, Lab $lab): bool
    {
        $programId = (string) Lab::query()->whereKey($lab->getKey())->value('program_id');

        if ($programId === '') {
            return false;
        }

        return $this->roleAssignments()
            ->where('role', $role)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('scope_type', 'lab')->where('scope_key', $lab->getKey()))
                ->orWhere(fn ($q) => $q->where('scope_type', 'program')->where('scope_key', $programId)))
            ->exists();
    }
}
