# Pola Kode Kritis — Buka Jalan

Pola acuan, bukan kode final. Sesuaikan namespace dengan `app/Modules/<Modul>/`.
Laravel 13 / PHP 8.4 / MySQL 8; Next.js App Router + TypeScript.

---

## 1. Konfirmasi registrasi dengan kuota atomik (AC03, AC04, AC05)

```php
// app/Modules/Registration/Actions/ConfirmRegistration.php
namespace App\Modules\Registration\Actions;

use App\Modules\Registration\Models\{Registration, Lab};
use App\Modules\Registration\Events\{RegistrationConfirmed, RegistrationWaitlisted};
use App\Modules\Passport\Models\Passport;
use Illuminate\Support\Facades\DB;

final class ConfirmRegistration
{
    /** Dipanggil SETELAH email terverifikasi. Idempoten. */
    public function __invoke(string $registrationId): Registration
    {
        return DB::transaction(function () use ($registrationId) {
            $reg = Registration::whereKey($registrationId)->lockForUpdate()->firstOrFail();

            // Idempoten: status final tidak diproses ulang
            if ($reg->status !== 'pending_verification') {
                return $reg;
            }

            // Kunci baris lab -> serialisasi perhitungan kapasitas
            $lab = Lab::whereKey($reg->lab_id)
                ->where('program_id', $reg->program_id)
                ->lockForUpdate()->firstOrFail();

            $taken = Registration::where('lab_id', $lab->id)
                ->where('status', 'confirmed')->count();

            if ($taken < $lab->capacity) {
                $reg->forceFill(['status' => 'confirmed', 'confirmed_at' => now()])->save();
                Passport::firstOrCreate(['registration_id' => $reg->id], ['status' => 'active']);
                DB::afterCommit(fn () => event(new RegistrationConfirmed($reg->id)));
            } else {
                $reg->forceFill(['status' => 'waitlisted'])->save();
                DB::afterCommit(fn () => event(new RegistrationWaitlisted($reg->id)));
            }
            return $reg;
        });
    }
}
```

Catatan:
- Email konfirmasi dikirim lewat `notification_outbox` (event_key unik, mis. `reg.confirmed:{id}`) oleh listener setelah commit.
- Promosi waitlist saat pembatalan: transaksi yang sama — lock lab, set `cancelled`, ambil `waitlisted` tertua `FOR UPDATE SKIP LOCKED`, konfirmasi.
- Transisi status lewat satu `RegistrationStateMachine::assertCan($from, $to)`; selain diagram §8.2 → `409 STATE_CONFLICT`.

Test AC04 (Pest):
```php
it('tidak mengonfirmasi dua peserta untuk slot terakhir', function () {
    $lab = Lab::factory()->create(['capacity' => 1]);
    [$a, $b] = Registration::factory()->count(2)->pending()->for($lab)->create();
    // Jalankan paralel di test MySQL nyata (bukan sqlite) via proses terpisah / pcntl_fork
    runConcurrently(fn () => app(ConfirmRegistration::class)($a->id),
                    fn () => app(ConfirmRegistration::class)($b->id));
    expect(Registration::where('lab_id', $lab->id)->where('status', 'confirmed')->count())->toBe(1);
});
```
> Test konkurensi WAJIB di MySQL 8, bukan SQLite (SQLite tidak punya row lock).

---

## 2. Penerbitan stempel idempoten (AC07)

```php
// app/Modules/Mission/Actions/AwardStamp.php
final class AwardStamp
{
    public function __invoke(string $passportId, string $missionCode, string $sourceType,
                             string $sourceId, ?string $verifiedBy = null): void
    {
        $def = MissionDefinition::current('buka-jalan', $missionCode); // explore|connect|start
        try {
            PassportStamp::create([
                'passport_id' => $passportId,
                'mission_definition_id' => $def->id,
                'awarded_at' => now(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'verified_by' => $verifiedBy,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // sudah ada -> no-op (idempoten)
        }
    }
}
```

Listener (semua `ShouldHandleEventsAfterCommit`):

| Event | Stempel | Syarat |
|---|---|---|
| `PathSelected` | explore | jalur valid; hanya terbit sekali walau jalur diubah |
| `ActivityConfirmedByFacilitator` | connect | `verified_by` = fasilitator dengan assignment ke lab peserta |
| `ActionPlanCreated` | start | plan valid (goal+action) |

Tidak ada route `POST /admin/stamps`. Revoke: `RevokeStamp(stampId, reason, actor)` → set `revoked_at`, `reason`, tulis `audit_logs`.

Progres:
```php
$active = $passport->stamps()->whereNull('revoked_at')->count();
$percent = (int) round($active / 3 * 100); // 0, 33, 67, 100
```

---

## 3. Action plan versioned (AC08)

```php
DB::transaction(function () use ($passport, $data) {
    $passport = Passport::whereKey($passport->id)->lockForUpdate()->first();
    $current = $passport->actionPlans()->where('status', 'active')->first();
    $plan = ActionPlan::create([
        'passport_id' => $passport->id,
        'version' => ($passport->actionPlans()->max('version') ?? 0) + 1,
        'goal' => $data['goal'], 'action' => $data['action'],
        'barrier' => $data['barrier'] ?? null, 'due_date' => $data['due_date'] ?? null,
        'support_needed' => $data['support_needed'] ?? null,
        'status' => 'active', 'supersedes_id' => $current?->id,
    ]);
    $current?->update(['status' => 'superseded']);
    DB::afterCommit(fn () => event(new ActionPlanCreated($plan->id)));
    return $plan; // 201
});
```
Verifikasi melekat pada `progress_updates` milik plan tertentu → plan baru otomatis tanpa verifikasi.

---

## 4. Policy ter-scope (AC06, AC13)

```php
// app/Modules/Passport/Policies/PassportPolicy.php
public function view(User $user, Passport $passport): bool
{
    return $passport->registration->user_id === $user->id;   // owner only
}

// app/Modules/Participation/Policies/AttendancePolicy.php
public function record(User $user, Registration $reg): bool
{
    return $user->hasRoleScoped('facilitator', 'lab', $reg->lab_id);
}

// app/Modules/FollowUp/Policies/VerificationPolicy.php
public function verify(User $user, ProgressUpdate $u): bool
{
    $programId = $u->actionPlan->passport->registration->program_id;
    return $user->hasRoleScoped('follow_up_officer', 'program', $programId)
        && $u->reporter_id !== $user->id;   // tidak memverifikasi diri sendiri
}
```
`hasRoleScoped` membaca `role_assignments(role, scope_type, scope_id)`. Default `Gate::before` → **tidak** memberi Super Admin akses data pribadi otomatis; gunakan break-glass yang diaudit.

Controller: gunakan route model binding + `$this->authorize()`; untuk resource milik orang lain kembalikan 404 (`->firstOrFail()` dengan scope owner) bukan 403.

---

## 5. Verifikasi email aman

```php
// simpan
$plain = Str::random(64);
EmailVerificationToken::create([
  'user_id' => $user->id, 'token_hash' => hash('sha256', $plain),
  'expires_at' => now()->addMinutes(30),
]);
// link: https://punyakesempatan.id/verifikasi-email?t={$plain}  (GET = halaman + tombol)
// konsumsi: POST /api/v1/auth/verify-email {token}
$row = EmailVerificationToken::where('token_hash', hash('sha256', $token))
    ->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
```
Jangan log `$plain`. Throttle resend (mis. 3/jam/email).

---

## 6. Idempotency middleware

Header `Idempotency-Key`. Simpan `(key, actor_id|ip, route, payload_sha256) → response` 24 jam.
Key sama + payload beda → `409 IDEMPOTENCY_MISMATCH`. Terapkan pada: registrasi, cancel,
action-plans, progress, attendance, verification.

---

## 7. Error envelope

```php
// bootstrap/app.php -> withExceptions
return response()->json(['error' => [
    'code' => $code, 'message' => $message,
    'fields' => $fields ?: (object) [], 'request_id' => request()->header('X-Request-Id'),
]], $status);
```
Kode: `INVALID_LAB`, `REGISTRATION_CLOSED`, `STATE_CONFLICT`, `CAPACITY_CONFLICT`,
`IDEMPOTENCY_MISMATCH`, `RATE_LIMITED`, `VALIDATION_FAILED`.

---

## 8. BFF Next.js (session opaque, tanpa token di browser)

```ts
// apps/web/app/api/bff/[...path]/route.ts
import { cookies } from "next/headers";
import { NextRequest, NextResponse } from "next/server";

const API = process.env.BACKEND_INTERNAL_URL!; // jaringan privat
const SVC = process.env.BFF_SERVICE_SECRET!;   // hanya di server

async function proxy(req: NextRequest, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;
  const sid = (await cookies()).get("bj_sid")?.value;   // HttpOnly; Secure; SameSite=Lax
  const headers = new Headers({
    "Content-Type": "application/json",
    "X-Request-Id": crypto.randomUUID(),
    "X-BFF-Auth": SVC,                                    // backend verifikasi
  });
  if (sid) headers.set("X-Session-Ref", sid);            // backend resolve sesi, BUKAN percaya user id
  const idem = req.headers.get("Idempotency-Key");
  if (idem) headers.set("Idempotency-Key", idem);
  // Jangan teruskan header identitas apa pun dari browser.
  const res = await fetch(`${API}/api/v1/${path.join("/")}${req.nextUrl.search}`, {
    method: req.method, headers,
    body: ["GET", "HEAD"].includes(req.method) ? undefined : await req.text(),
    cache: "no-store",
  });
  const out = new NextResponse(res.body, { status: res.status });
  out.headers.set("Content-Type", res.headers.get("Content-Type") ?? "application/json");
  out.headers.set("Cache-Control", "no-store");
  return out;
}
export { proxy as GET, proxy as POST, proxy as PUT, proxy as PATCH, proxy as DELETE };
```
CSRF: cek header `Origin` = origin portal untuk mutasi + token CSRF double-submit.
Halaman `/buka-jalan/paspor/**`: `export const metadata = { robots: { index: false } }` dan `dynamic = "force-dynamic"`.

---

## 9. Query VOP (AC12)

```sql
-- :program_id, :cohort_start, :window_end (UTC)
SELECT COUNT(DISTINCT r.user_id) AS vop
FROM verifications v
JOIN progress_updates pu ON pu.id = v.progress_update_id
JOIN action_plans ap     ON ap.id = pu.action_plan_id
JOIN passports p         ON p.id = ap.passport_id
JOIN registrations r     ON r.id = p.registration_id
JOIN attendance a        ON a.registration_id = r.id AND a.status IN ('attended','completed')
WHERE r.program_id = :program_id
  AND v.decision = 'verified'
  AND v.verified_at <= :window_end
  -- verifications append-only: pencabutan = baris baru decision='revoked'
  AND NOT EXISTS (
    SELECT 1 FROM verifications v2
    WHERE v2.progress_update_id = v.progress_update_id
      AND v2.decision = 'revoked'
      AND v2.verified_at > v.verified_at
      AND v2.verified_at <= :window_end)
  AND pu.submitted_at >= :cohort_start;
-- Denominator: COUNT(DISTINCT r.user_id) peserta hadir. Tampilkan cut-off.
-- Sembunyikan sel agregat dengan n < ambang publikasi (TBD, mis. 5).
```

---

## 10. Follow-up D+7/30/90 (AC11)

```php
$eventDate = CarbonImmutable::parse($program->starts_at)->setTimezone('Asia/Jakarta')->startOfDay();
foreach ([7, 30, 90] as $d) {
    FollowUp::firstOrCreate(
        ['passport_id' => $passport->id, 'checkpoint_days' => $d],
        ['due_at' => $eventDate->addDays($d)->utc(), 'status' => 'scheduled']
    );
}
// Reminder hanya jika consents(purpose='follow_up') aktif (withdrawn_at NULL).
```
Untuk 19 Des 2026 → 26 Des 2026, 18 Jan 2027, 19 Mar 2027 (jadikan test fixture).
