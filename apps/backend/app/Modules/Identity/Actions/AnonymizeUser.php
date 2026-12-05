<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Services\SessionManager;
use App\Modules\Registration\Actions\PromoteWaitlist;
use App\Modules\Registration\Models\Registration;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiException;
use App\Support\Privacy\PrivacyLedger;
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

    /**
     * @param  User|null  $actor  null = penerapan ulang dari ledger (CLI) setelah restore backup
     * @param  string|null  $deletionRequestId  ditandai `completed` dalam transaksi yang sama
     */
    public function __invoke(?User $actor, User $user, ?string $deletionRequestId = null): void
    {
        if ($user->roleAssignments()->exists()) {
            throw ApiException::stateConflict('Akun staf: cabut semua role terlebih dahulu.');
        }

        $labsToPromote = [];
        $done = DB::transaction(function () use ($actor, $user, $deletionRequestId, &$labsToPromote) {
            // Serialisasi per pengguna: dua super admin yang memproses bersamaan → sekali saja.
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($deletionRequestId !== null) {
                DB::table('deletion_requests')->where('id', $deletionRequestId)->where('status', 'pending')
                    ->update(['status' => 'completed', 'processed_at' => now(), 'processed_by' => $actor?->id]);
            }
            if ($locked->status === 'deleted') {
                return false; // idempoten
            }

            $active = Registration::query()->where('user_id', $user->id)
                ->whereIn('status', [Registration::PENDING, Registration::CONFIRMED, Registration::WAITLISTED])->lockForUpdate()->get();
            foreach ($active as $reg) {
                if ($reg->status === Registration::CONFIRMED) {
                    $labsToPromote[] = $reg->lab_id;
                }
                $reg->forceFill(['status' => Registration::CANCELLED, 'cancelled_at' => now()])->save();
            }

            $registrationIds = DB::table('registrations')->where('user_id', $user->id)->pluck('id');
            $passportIds = DB::table('passports')->whereIn('registration_id', $registrationIds)->pluck('id');
            DB::table('passports')->whereIn('id', $passportIds)->update(['status' => 'closed']);
            DB::table('follow_ups')->whereIn('passport_id', $passportIds)->where('status', 'scheduled')->update(['status' => 'opted_out']);

            // Teks bebas milik peserta & teks bebas staf TENTANG peserta.
            $planIds = DB::table('action_plans')->whereIn('passport_id', $passportIds)->pluck('id');
            DB::table('action_plans')->whereIn('id', $planIds)->update(['goal' => '[dihapus]', 'action' => '[dihapus]', 'barrier' => null, 'support_needed' => null]);
            $updateIds = DB::table('progress_updates')->whereIn('action_plan_id', $planIds)->pluck('id');
            DB::table('progress_updates')->whereIn('id', $updateIds)->update(['note' => null, 'evidence_ref' => null]);
            // Alasan verifikasi = "Label terstruktur — catatan petugas": catatan bebas dibuang.
            DB::table('verifications')->whereIn('progress_update_id', $updateIds)->where('reason', 'like', '% — %')
                ->update(['reason' => DB::raw("SUBSTRING_INDEX(reason, ' — ', 1)")]);
            // Langkah Januari (teks bebas) dihapus dari SEMUA versi Check-In & seluruh riwayat revisi.
            $assessmentIds = DB::table('assessments')->whereIn('registration_id', $registrationIds)->pluck('id');
            DB::table('assessments')->whereIn('id', $assessmentIds)->update(['answers_json' => DB::raw("JSON_REMOVE(answers_json, '$.january_step')")]);
            DB::table('assessment_revisions')->whereIn('assessment_id', $assessmentIds)->update(['answers_json' => DB::raw("JSON_REMOVE(answers_json, '$.january_step')")]);

            // Akses & komunikasi.
            $this->sessions->revokeAllFor($user);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('email_verification_tokens')->where('user_id', $user->id)->delete();
            DB::table('staff_recovery_codes')->where('user_id', $user->id)->delete(); // bekas staf
            DB::table('staff_mfa')->where('user_id', $user->id)->delete();
            DB::table('notification_outbox')->where('recipient_id', $user->id)->where('status', 'pending')->delete();
            foreach (['service', 'follow_up', 'research_aggregate'] as $purpose) {
                $this->consents->withdraw($user, $purpose);
            }

            $placeholder = "deleted+{$user->id}@invalid.local";
            $locked->forceFill([
                'name' => 'Peserta dihapus',
                'email' => $placeholder,
                'normalized_email' => $placeholder,
                'password' => null,
                'email_verified_at' => null,
                'status' => 'deleted',
            ])->save();

            $this->audit->record($actor?->id, 'user.anonymized', 'user', $user->id, ['count' => count($labsToPromote)]);
            // Ledger di luar DB: anonimisasi diterapkan ulang bila DB dipulihkan dari backup lama.
            DB::afterCommit(fn () => PrivacyLedger::append('anonymized', $user->id));

            return true;
        }, attempts: 3);

        // Kursi yang dilepas → promosi hanya bila auto-promote aktif; aturan program (published,
        // belum dimulai) dijaga PromoteWaitlist (review QA E08 M2).
        if ($done && config('bukajalan.registration.auto_promote_waitlist')) {
            foreach (array_unique($labsToPromote) as $labId) {
                ($this->promote)($labId);
            }
        }
    }
}
