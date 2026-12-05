<?php

/**
 * Permintaan penghapusan data → anonimisasi oleh super admin (§9, §14, ADR-019).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Identity\Support\Totp;
use App\Modules\Participation\Models\Assessment;
use App\Modules\Participation\Support\CheckInSchema;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published']);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 1, 'status' => 'open']);

    $this->user = User::factory()->create(['name' => 'Ani Rahasia', 'email' => 'ani.rahasia@example.test']);
    $this->reg = Registration::query()->forceCreate(['user_id' => $this->user->id, 'program_id' => $this->program->id, 'lab_id' => $this->lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    $this->passport = Passport::query()->create(['registration_id' => $this->reg->id, 'status' => 'active']);
    app(ConsentService::class)->grant($this->user, 'follow_up');
    $this->token = sessionFor($this->user);
});

function drAdmin(): array
{
    $admin = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'scope_type' => 'global']);
    $secret = Totp::generateSecret();
    DB::table('staff_mfa')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $admin->id, 'secret' => encrypt($secret, false), 'confirmed_at' => now()]);
    $code = strtolower(Str::random(10));
    DB::table('staff_recovery_codes')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $admin->id, 'code_hash' => hash('sha256', $code)]);
    test()->withoutVite()->actingAs($admin, 'staff')->withSession(['staff.mfa_passed' => true]);

    return [$admin, $code];
}

it('peserta mengajukan penghapusan dengan konfirmasi eksplisit; idempoten', function () {
    $this->postJson('/api/v1/me/deletion-request', [], bffHeaders($this->token))->assertStatus(422);
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/me/deletion-request', ['confirm' => true], bffHeaders($this->token))->assertCreated();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/me/deletion-request', ['confirm' => true], bffHeaders($this->token))->assertOk();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me/deletion-request', bffHeaders($this->token))->assertJsonPath('data.status', 'pending');

    expect(DB::table('deletion_requests')->count())->toBe(1);
});

it('super admin menganonimkan dengan step-up MFA: identitas & teks bebas hilang, agregat tetap', function () {
    // Data peserta: rencana (teks bebas), Check-In, kehadiran; peserta waitlist lain menunggu kursi.
    DB::table('action_plans')->insert(['id' => strtolower((string) Str::ulid()), 'passport_id' => $this->passport->id, 'version' => 1,
        'goal' => 'Tujuan pribadi', 'action' => 'Langkah pribadi', 'barrier' => 'Hambatan pribadi', 'status' => 'active',
        'progress_status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
    Assessment::query()->create(['registration_id' => $this->reg->id, 'schema_version' => CheckInSchema::VERSION, 'submitted_at' => now(),
        'answers_json' => ['opportunity' => 'skill', 'barrier' => 'biaya', 'support' => ['mentor'], 'january_step' => 'Rahasia']]);
    DB::table('attendance')->insert(['id' => strtolower((string) Str::ulid()), 'registration_id' => $this->reg->id, 'session_key' => 'online-lab',
        'status' => 'attended', 'recorded_at' => now(), 'first_attended_at' => now()]);
    $waiting = Registration::query()->forceCreate(['user_id' => User::factory()->create()->id, 'program_id' => $this->program->id,
        'lab_id' => $this->lab->id, 'status' => 'waitlisted', 'waitlisted_at' => now()]);

    $this->postJson('/api/v1/me/deletion-request', ['confirm' => true], bffHeaders($this->token))->assertCreated();
    $requestId = DB::table('deletion_requests')->value('id');
    [$admin, $code] = drAdmin();

    $res = $this->get('/admin/akses')->assertOk()->assertInertia(fn ($p) => $p->where('deletions.0.active_registrations', 1)->missing('deletions.0.email'));
    expect($res->getContent())->not->toContain('Ani Rahasia')->not->toContain('ani.rahasia'); // identitas pemohon tidak ditampilkan
    $this->post("/admin/akses/penghapusan/{$requestId}/proses", ['code' => '000000'])->assertSessionHasErrors('code');
    expect($this->user->fresh()->name)->toBe('Ani Rahasia');

    $this->post("/admin/akses/penghapusan/{$requestId}/proses", ['code' => $code])->assertSessionHasNoErrors();

    $u = $this->user->fresh();
    expect($u->name)->toBe('Peserta dihapus')
        ->and($u->email)->toBe("deleted+{$u->id}@invalid.local")
        ->and($u->status)->toBe('deleted')
        ->and($this->reg->fresh()->status)->toBe('cancelled')
        ->and($waiting->fresh()->status)->toBe('confirmed') // kursi dilepas → waitlist dipromosikan
        ->and(app(ConsentService::class)->hasActive($u, 'follow_up'))->toBeFalse()
        ->and(DB::table('action_plans')->value('goal'))->toBe('[dihapus]')
        ->and(DB::table('action_plans')->value('barrier'))->toBeNull()
        ->and(Assessment::query()->sole()->answers_json)->not->toHaveKey('january_step')->toHaveKey('opportunity')
        ->and(DB::table('attendance')->count())->toBe(1)
        ->and(DB::table('deletion_requests')->value('status'))->toBe('completed')
        ->and(DB::table('audit_logs')->where('action', 'user.anonymized')->where('actor_id', $admin->id)->count())->toBe(1);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', bffHeaders($this->token))->assertUnauthorized();
    expect(json_encode(DB::table('users')->where('id', $u->id)->first()))->not->toContain('Rahasia')->not->toContain('ani.rahasia');
});

it('menolak anonimisasi akun staf dan dapat menolak permintaan dengan alasan', function () {
    RoleAssignment::query()->create(['user_id' => $this->user->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id]);
    $this->postJson('/api/v1/me/deletion-request', ['confirm' => true], bffHeaders($this->token))->assertCreated();
    $requestId = DB::table('deletion_requests')->value('id');
    [, $code] = drAdmin();

    $this->post("/admin/akses/penghapusan/{$requestId}/proses", ['code' => $code])->assertSessionHasErrors('action');
    expect($this->user->fresh()->name)->toBe('Ani Rahasia');

    $this->post("/admin/akses/penghapusan/{$requestId}/tolak", ['reason_code' => 'bebas'])->assertSessionHasErrors('reason_code');
    $this->post("/admin/akses/penghapusan/{$requestId}/tolak", ['reason_code' => 'kewajiban_hukum'])->assertSessionHasNoErrors();
    expect(DB::table('deletion_requests')->value('status'))->toBe('rejected')
        ->and(DB::table('audit_logs')->where('action', 'deletion.rejected')->count())->toBe(1);
});
