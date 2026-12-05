<?php

namespace App\Modules\Admin\Support;

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scope data staf (Blueprint §9: role + scope program/lab; deny by default).
 * Super Admin TIDAK otomatis memperoleh scope operasional (akses data pribadi dibatasi).
 */
final class StaffScope
{
    /** Lab yang dapat diakses untuk sebuah role: assignment pada lab atau program induknya. */
    public static function labs(User $user, string $role): Builder
    {
        $assignments = $user->roleAssignments()->where('role', $role)->get(['scope_type', 'scope_id']);
        $labIds = $assignments->where('scope_type', 'lab')->pluck('scope_id')->all();
        $programIds = $assignments->where('scope_type', 'program')->pluck('scope_id')->all();

        return Lab::query()->where(fn (Builder $q) => $q
            ->whereIn('id', $labIds ?: ['-'])
            ->orWhereIn('program_id', $programIds ?: ['-']));
    }

    /** Program yang dapat dikelola untuk role ber-scope program. */
    public static function programs(User $user, string $role): Builder
    {
        $programIds = $user->roleAssignments()->where('role', $role)->where('scope_type', 'program')->pluck('scope_id')->all();

        return Program::query()->whereIn('id', $programIds ?: ['-']);
    }

    /**
     * Program untuk laporan agregat (tanpa data pribadi): super_admin/research_viewer global → semua;
     * program_manager/research_viewer ber-scope program → program tersebut.
     */
    public static function reportPrograms(User $user): Builder
    {
        $assignments = $user->roleAssignments()->whereIn('role', ['super_admin', 'research_viewer', 'program_manager'])->get(['role', 'scope_type', 'scope_id']);
        if ($assignments->contains(fn ($a) => $a->scope_type === 'global')) {
            return Program::query();
        }

        return Program::query()->whereIn('id', $assignments->where('scope_type', 'program')->pluck('scope_id')->all() ?: ['-']);
    }

    /** Program yang peluangnya boleh dikurasi: content_editor (global/program) atau program_manager. */
    public static function opportunityPrograms(User $user, bool $publish = false): Builder
    {
        $roles = $publish ? ['program_manager'] : ['content_editor', 'program_manager'];
        $assignments = $user->roleAssignments()->whereIn('role', $roles)->get(['scope_type', 'scope_id']);
        if ($assignments->contains(fn ($a) => $a->scope_type === 'global')) {
            return Program::query();
        }

        return Program::query()->whereIn('id', $assignments->where('scope_type', 'program')->pluck('scope_id')->all() ?: ['-']);
    }

    /** Program untuk Issue & Action Log: semua staf operasional ber-scope program/lab di program tsb. */
    public static function issuePrograms(User $user): Builder
    {
        $assignments = $user->roleAssignments()->whereIn('role', ['program_manager', 'follow_up_officer', 'facilitator'])->get(['scope_type', 'scope_id']);
        $programIds = $assignments->where('scope_type', 'program')->pluck('scope_id')
            ->merge(Lab::query()->whereIn('id', $assignments->where('scope_type', 'lab')->pluck('scope_id')->all() ?: ['-'])->pluck('program_id'))
            ->unique()->values()->all();

        return Program::query()->whereIn('id', $programIds ?: ['-']);
    }

    public static function hasAnyRole(User $user, array $roles): bool
    {
        return $user->roleAssignments()->whereIn('role', $roles)->exists();
    }

    /** a***@domain — cukup untuk identifikasi operasional tanpa membuka alamat lengkap. */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
