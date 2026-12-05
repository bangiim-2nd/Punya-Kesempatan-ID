<?php

namespace App\Modules\Admin\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Notification\Services\OutboxWriter;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pemberian role staf ter-scope (§9, ADR-009/014). Dipakai Admin Center & `staff:invite`.
 * - Matriks role × scope dijaga CHECK constraint; scope harus menunjuk program/lab yang ada.
 * - Akun baru / belum bersandi → undangan atur sandi lewat outbox (token `staff_invite`).
 * - Peserta bersandi yang pertama kali menjadi staf → sandi dikosongkan & diundang ulang.
 * - Selalu diaudit (`role.assigned`), aktor null = CLI.
 */
final class AssignStaffRole
{
    public function __construct(private AuditLogger $audit, private OutboxWriter $outbox, private SessionManager $sessions) {}

    /** @return array{assignment: RoleAssignment, invited: bool, created: bool} */
    public function __invoke(?User $actor, string $email, string $name, string $role, string $scopeType, ?string $scopeId): array
    {
        if (! in_array($role, RoleAssignment::ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'Role tidak dikenal.']);
        }
        $scopeId = $scopeType === 'global' ? null : $scopeId;
        $scopeExists = match ($scopeType) {
            'global' => true,
            'program' => $scopeId !== null && Program::query()->whereKey($scopeId)->exists(),
            'lab' => $scopeId !== null && Lab::query()->whereKey($scopeId)->exists(),
            default => false,
        };
        if (! $scopeExists) {
            throw ValidationException::withMessages(['scope_id' => 'Scope tidak ditemukan.']);
        }

        try {
            [$user, $assignment, $created] = DB::transaction(function () use ($email, $name, $role, $scopeType, $scopeId) {
                $user = User::query()->where('normalized_email', User::normalizeEmail($email))->lockForUpdate()->first();
                if ($user === null) {
                    $user = new User(['name' => $name, 'email' => $email]);
                    $user->forceFill(['status' => 'active'])->save();
                }
                $wasStaff = $user->roleAssignments()->exists();
                $assignment = RoleAssignment::query()->firstOrCreate([
                    'user_id' => $user->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId,
                ]);

                // Peserta bersandi yang baru menjadi staf: sandi peserta (kebijakan lebih lemah) tidak
                // boleh menjadi kredensial admin → kosongkan & wajib atur sandi via undangan staf.
                if (! $wasStaff && $user->password !== null) {
                    $user->forceFill(['password' => null])->save();
                    $this->sessions->revokeAllFor($user);
                }

                return [$user, $assignment, $assignment->wasRecentlyCreated];
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['role' => 'Kombinasi role dan scope tidak sah (lihat ADR-009).']);
        }

        if ($created) {
            $this->audit->record($actor?->id, 'role.assigned', 'role_assignment', $assignment->id, ['role' => $role, 'scope_type' => $scopeType]);
        }

        $invite = $user->password === null;
        if ($invite) {
            $this->outbox->enqueue($user, 'staff.invite', 'staff.invite:'.$user->id.':'.Str::ulid());
        }

        return ['assignment' => $assignment, 'invited' => $invite, 'created' => $created];
    }
}
