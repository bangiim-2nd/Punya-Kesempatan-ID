<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Pengguna (peserta & staf). Data minimal: nama + email (Blueprint §16).
 * Tetap di App\Models untuk kompatibilitas auth provider Laravel; logika
 * identitas (verifikasi, consent, RBAC) berada di App\Modules\Identity (E03).
 */
#[Fillable(['name', 'email', 'normalized_email'])]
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
        ];
    }
}
