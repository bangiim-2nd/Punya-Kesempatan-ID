<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Participation\Support\CheckInSchema;
use App\Modules\Registration\Actions\PromoteWaitlist;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Anonimisasi peserta atas permintaan penghapusan (§9, ADR-019).
 *
 * Dihapus/dikosongkan: nama, email, sandi, sesi (portal & admin), token email, email outbox
 * yang belum terkirim, teks bebas (rencana, catatan kemajuan, langkah Check-In).
 * Dicabut: semua consent aktif (catatan consent tetap — tanpa data pribadi).
 * Registrasi aktif dibatalkan TANPA email (alamat sudah tidak ada) → waitlist dipromosikan.
 * Dipertahankan sebagai data anonim: kehadiran, stempel, verifikasi, jawaban pilihan Check-In
 * — agar laporan agregat dengan cut-off lampau tidak berubah surut (§15).
 * Staf ber-role ditolak (cabut role dulu).
 */
final class AnonymizeUser
{
    public function __construct(
        private ConsentService $consents,
        private SessionManager $sessions,
        private PromoteWaitlist $promote,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, User $user): void
    {
        if ($user->roleAssignments()->exists()) {
            throw ApiException::stateConflict('Akun staf: cabut semua role terlebih dahulu.');
        }
        if ($user->status === 'deleted') {
            return; // idempoten
        }

        $labsToPromote = [];
        DB::transaction(function () use ($user, &$labsToPromote) {
            $active = Registration::query()->where('user_id', $user->id)
                ->whereIn('status', [Registration::PENDING, Registration::CONFIRMED, Registration::WAITLISTED])->lockForUpdate()->get();
            foreach ($active as $reg) {
                if ($reg->status === Registration::CONFIRMED) {
                    $labsToPromote[] = $reg->lab_id;
                }
                $reg->forceFill(['status' => Registration::CANCELLED, 'cancelled_at' => now()])->save();
            }

            $passportIds = DB::table('passports')->join('registrations', 'registrations.id', '=', 'passports.registration_id')
                ->where('registrations.user_id', $user->id)->pluck('passports.id');
            DB::table('passports')->whereIn('id', $passportIds)->update(['status' => 'closed']);
            DB::table('follow_ups')->whereIn('passport_id', $passportIds)->where('status', 'scheduled')->update(['status' => 'opted_out']);

            // Teks bebas milik peserta.
            $planIds = DB::table('action_plans')->whereIn('passport_id', $passportIds)->pluck('id');
            DB::table('action_plans')->whereIn('id', $planIds)->update(['goal' => '[dihapus]', 'action' => '[dihapus]', 'barrier' => null, 'support_needed' => null]);
            DB::table('progress_updates')->whereIn('action_plan_id', $planIds)->update(['note' => null, 'evidence_ref' => null]);
            DB::table('assessments')->whereIn('registration_id', DB::table('registrations')->where('user_id', $user->id)->select('id'))
                ->where('schema_version', CheckInSchema::VERSION)
                ->update(['answers_json' => DB::raw("JSON_REMOVE(answers_json, '$.january_step')")]);

            // Akses & komunikasi.
            $this->sessions->revokeAllFor($user);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('email_verification_tokens')->where('user_id', $user->id)->delete();
            DB::table('notification_outbox')->where('recipient_id', $user->id)->where('status', 'pending')->delete();
            foreach (['service', 'follow_up', 'research_aggregate'] as $purpose) {
                $this->consents->withdraw($user, $purpose);
            }

            $placeholder = "deleted+{$user->id}@invalid.local";
            $user->forceFill([
                'name' => 'Peserta dihapus',
                'email' => $placeholder,
                'normalized_email' => $placeholder,
                'password' => null,
                'email_verified_at' => null,
                'status' => 'deleted',
            ])->save();
        });

        $this->audit->record($actor->id, 'user.anonymized', 'user', $user->id, ['count' => count($labsToPromote)]);

        foreach (array_unique($labsToPromote) as $labId) {
            ($this->promote)($labId);
        }
    }
}
