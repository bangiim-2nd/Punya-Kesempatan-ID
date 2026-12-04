<?php

/**
 * E06 — My Next Step & verifikasi (§8.4): AC08 + stempel Start (AC07) + AC06.
 */

use App\Models\User;
use App\Modules\ActionPlan\Actions\ReviewProgress;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\ActionPlan\Models\Verification;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use App\Support\Http\ApiException;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published', 'starts_at' => now()->addDays(3)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10, 'status' => 'open']);
    $other = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $this->otherLab = Lab::query()->create(['program_id' => $other->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 10, 'status' => 'open']);

    $this->user = User::factory()->create();
    $reg = Registration::query()->create(['user_id' => $this->user->id, 'program_id' => $this->program->id, 'lab_id' => $this->lab->id, 'status' => 'confirmed']);
    $this->passport = Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    $this->token = sessionFor($this->user);
});

function planPayload(array $o = []): array
{
    return array_merge(['goal' => 'Membuat portofolio', 'action' => 'Menyusun satu contoh karya'], $o);
}

function postPlan(array $payload = [], ?string $token = null, ?string $passportId = null)
{
    app('auth')->forgetGuards();

    return test()->postJson('/api/v1/me/passports/'.($passportId ?? test()->passport->id).'/action-plans', planPayload($payload),
        bffHeaders($token ?? test()->token) + ['Idempotency-Key' => (string) Str::uuid()]);
}

function postProgress(string $planId, string $status, ?string $token = null)
{
    app('auth')->forgetGuards();

    return test()->postJson("/api/v1/me/action-plans/{$planId}/progress", ['reported_status' => $status],
        bffHeaders($token ?? test()->token) + ['Idempotency-Key' => (string) Str::uuid()]);
}

function officerFor(Lab $lab, string $scope = 'program'): User
{
    $o = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $o->id, 'role' => 'follow_up_officer', 'scope_type' => $scope,
        'scope_id' => $scope === 'program' ? $lab->program_id : $lab->id]);

    return $o;
}

// ------------------------------------------------------------- simpan ----

it('menyimpan rencana v1 aktif dan menerbitkan stempel Start', function () {
    postPlan(['barrier' => 'Belum tahu formatnya', 'due_date' => now('Asia/Jakarta')->addDays(7)->toDateString()])
        ->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.progress_status', 'not_started');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/passports/{$this->passport->id}", bffHeaders($this->token))
        ->assertJsonPath('data.missions.2.awarded', true);
});

it('memvalidasi goal/action wajib, panjang maksimum, dan tanggal WIB', function (array $bad, string $field) {
    postPlan($bad)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'goal kosong' => [['goal' => '  '], 'goal'],
    'goal > 120' => [['goal' => str_repeat('a', 121)], 'goal'],
    'action kosong' => [['action' => ''], 'action'],
    'action > 240' => [['action' => str_repeat('a', 241)], 'action'],
    'barrier > 240' => [['barrier' => str_repeat('a', 241)], 'barrier'],
    'tanggal lampau' => [['due_date' => now('Asia/Jakarta')->subDay()->toDateString()], 'due_date'],
    'format tanggal' => [['due_date' => '19/12/2026'], 'due_date'],
    'support > 240' => [['support_needed' => str_repeat('a', 241)], 'support_needed'],
]);

it('menyembunyikan paspor/rencana orang lain dengan 404 (AC06)', function () {
    $plan = postPlan()->json('data.id');
    $intruder = sessionFor(User::factory()->create());

    postPlan([], $intruder)->assertNotFound();
    postProgress($plan, 'in_progress', $intruder)->assertNotFound();
    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/passports/{$this->passport->id}/action-plans", bffHeaders($intruder))->assertNotFound();
});

// ----------------------------------------------------------------- AC08 ----

it('self-report selesai tidak pernah otomatis verified (AC08)', function () {
    $plan = postPlan()->json('data.id');

    postProgress($plan, 'self_reported_done')->assertCreated()->assertJsonPath('data.plan_progress_status', 'self_reported_done');
    postProgress($plan, 'verified')->assertStatus(422);

    expect(ActionPlan::query()->find($plan)->progress_status)->toBe('self_reported_done')
        ->and(Verification::query()->count())->toBe(0);
});

it('hanya petugas ter-scope yang dapat memverifikasi (AC08, AC13)', function (string $who) {
    $plan = postPlan()->json('data.id');
    postProgress($plan, 'self_reported_done');
    $update = ProgressUpdate::query()->sole();

    $actor = match ($who) {
        'peserta sendiri' => $this->user,
        'petugas program lain' => officerFor($this->otherLab),
        'super admin' => tap(User::factory()->create(), fn ($u) => RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'super_admin', 'scope_type' => 'global'])),
        'fasilitator lab' => tap(User::factory()->create(), fn ($u) => RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id])),
    };

    app(ReviewProgress::class)($actor, $update->id, 'verified');
})->with(['peserta sendiri', 'petugas program lain', 'super admin', 'fasilitator lab'])->throws(AuthorizationException::class);

it('petugas ter-scope memverifikasi; keputusan diaudit dan append-only', function () {
    $plan = postPlan()->json('data.id');
    postProgress($plan, 'self_reported_done');
    $officer = officerFor($this->lab);

    $v = app(ReviewProgress::class)($officer, ProgressUpdate::query()->value('id'), 'verified');

    expect(ActionPlan::query()->find($plan)->progress_status)->toBe('verified')
        ->and(DB::table('audit_logs')->where('action', 'progress.verified')->count())->toBe(1)
        ->and(fn () => $v->update(['decision' => 'revoked']))->toThrow(LogicException::class)
        ->and(fn () => $v->delete())->toThrow(LogicException::class);

    // Pencabutan = baris BARU.
    app(ReviewProgress::class)($officer, ProgressUpdate::query()->value('id'), 'revoked');
    expect(Verification::query()->pluck('decision')->sort()->values()->all())->toBe(['revoked', 'verified'])
        ->and(ActionPlan::query()->find($plan)->progress_status)->toBe('needs_revision');
});

it('rencana versi baru tidak mewarisi verifikasi lama (AC08)', function () {
    $v1 = postPlan()->json('data.id');
    postProgress($v1, 'self_reported_done');
    app(ReviewProgress::class)(officerFor($this->lab), ProgressUpdate::query()->value('id'), 'verified');

    postPlan(['goal' => 'Tujuan baru'])->assertCreated()->assertJsonPath('data.version', 2);
    app('auth')->forgetGuards();
    $v2 = $this->getJson("/api/v1/me/passports/{$this->passport->id}/action-plans", bffHeaders($this->token))->json('data.0');

    expect($v2['progress_status'])->toBe('not_started')
        ->and($v2['updates'])->toBe([])
        ->and(ActionPlan::query()->find($v1))->status->toBe('superseded')->progress_status->toBe('verified')
        ->and(ActionPlan::query()->where('passport_id', $this->passport->id)->where('status', 'active')->count())->toBe(1);

    $rows = $this->getJson("/api/v1/me/passports/{$this->passport->id}/action-plans", bffHeaders($this->token))->json('data');
    expect(array_column($rows, 'version'))->toBe([2, 1]);
});

it('menolak laporan pada versi yang sudah digantikan atau sudah verified', function () {
    $v1 = postPlan()->json('data.id');
    postPlan(['goal' => 'Baru']);
    postProgress($v1, 'in_progress')->assertStatus(409);

    $v2 = ActionPlan::query()->where('status', 'active')->value('id');
    postProgress($v2, 'self_reported_done');
    app(ReviewProgress::class)(officerFor($this->lab, 'lab'), ProgressUpdate::query()->where('action_plan_id', $v2)->value('id'), 'verified');
    postProgress($v2, 'in_progress')->assertStatus(409);
});

it('hanya mereview laporan "selesai" terbaru pada rencana aktif', function () {
    $plan = postPlan()->json('data.id');
    postProgress($plan, 'self_reported_done');
    $old = ProgressUpdate::query()->value('id');
    $this->travel(1)->seconds();
    postProgress($plan, 'in_progress');

    expect(fn () => app(ReviewProgress::class)(officerFor($this->lab), $old, 'verified'))
        ->toThrow(ApiException::class);
});

it('needs_revision memungkinkan peserta melapor lagi', function () {
    $plan = postPlan()->json('data.id');
    postProgress($plan, 'self_reported_done');
    app(ReviewProgress::class)(officerFor($this->lab), ProgressUpdate::query()->value('id'), 'needs_revision', 'Lampirkan konfirmasi mentor.');

    postProgress($plan, 'in_progress')->assertCreated()->assertJsonPath('data.plan_progress_status', 'in_progress');

    app('auth')->forgetGuards();
    $rows = $this->getJson("/api/v1/me/passports/{$this->passport->id}/action-plans", bffHeaders($this->token))->json('data.0.updates');
    expect($rows[1]['review'])->toBe(['decision' => 'needs_revision', 'reason' => 'Lampirkan konfirmasi mentor.']);
});

it('tidak menyimpan isi rencana (free text) di tabel idempotency (P2)', function () {
    postPlan(['goal' => 'Rahasia-Tujuan-X', 'barrier' => 'Hambatan-Sensitif-Y'])->assertCreated()
        ->assertJsonMissingPath('data.goal');

    $stored = DB::table('idempotency_keys')->pluck('response_body')->implode(' ');
    expect($stored)->not->toContain('Rahasia-Tujuan-X')->not->toContain('Hambatan-Sensitif-Y');
});
