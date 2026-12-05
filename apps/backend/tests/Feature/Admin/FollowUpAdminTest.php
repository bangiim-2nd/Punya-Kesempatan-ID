<?php

/**
 * Admin Follow-up D+7/30/90 (§14, AC11, AC13): scope petugas, status lewat tenggat, hambatan,
 * PIC ter-scope, tanpa kontak peserta, audit.
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\FollowUp\Models\FollowUp;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Services\ConsentService;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published']);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10, 'status' => 'open']);
    $other = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $this->otherLab = Lab::query()->create(['program_id' => $other->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 10, 'status' => 'open']);
});

function fuOfficer(string $scopeType, string $scopeId, bool $act = true): User
{
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'follow_up_officer', 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    if ($act) {
        test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);
    }

    return $u;
}

function fuCheckpoint(Lab $lab, int $days, string $dueAt, array $user = [], ?string $barrier = null): FollowUp
{
    $u = User::factory()->create($user);
    $reg = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    $passport = Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    if ($barrier !== null) {
        DB::table('action_plans')->insert(['id' => strtolower((string) Str::ulid()), 'passport_id' => $passport->id, 'version' => 1, 'goal' => 'G', 'action' => 'A',
            'barrier' => $barrier, 'status' => 'active', 'progress_status' => 'blocked', 'created_at' => now(), 'updated_at' => now()]);
    }

    return FollowUp::query()->forceCreate(['passport_id' => $passport->id, 'checkpoint_days' => $days, 'due_at' => $dueAt, 'status' => 'scheduled']);
}

it('menampilkan checkpoint lab ter-scope dengan status lewat tenggat dan hambatan, tanpa email', function () {
    fuOfficer('program', $this->program->id);
    $ani = fuCheckpoint($this->lab, 7, now()->subDay(), ['name' => 'Ani', 'email' => 'ani.rahasia@example.test'], 'Belum punya laptop');
    // Hambatan hanya tampil bila peserta bersedia ditindaklanjuti (consent follow_up aktif).
    $aniUser = User::query()->find(DB::table('passports')->join('registrations', 'registrations.id', '=', 'passports.registration_id')
        ->where('passports.id', $ani->passport_id)->value('registrations.user_id'));
    app(ConsentService::class)->grant($aniUser, 'follow_up');
    fuCheckpoint($this->lab, 30, now()->addDays(20), ['name' => 'Budi']);
    fuCheckpoint($this->otherLab, 7, now()->subDay(), ['name' => 'Citra']);

    $res = $this->get('/admin/tindak-lanjut')->assertOk()->assertInertia(fn (Assert $p) => $p->component('FollowUps')
        ->has('rows', 2)
        ->where('rows.0.name', 'Ani')->where('rows.0.status', 'overdue')->where('rows.0.plan.barrier', 'Belum punya laptop')
        ->where('summary.0.overdue', 1)->where('summary.1.scheduled', 1));
    expect($res->getContent())->not->toContain('ani.rahasia@')->not->toContain('Citra')
        ->and(DB::table('audit_logs')->where('action', 'pii.viewed')->count())->toBe(1);

    $this->get('/admin/tindak-lanjut?status=overdue&checkpoint=7')->assertInertia(fn (Assert $p) => $p->has('rows', 1));
});

it('menetapkan PIC hanya ke petugas ter-scope; checkpoint lab lain 404; diaudit', function () {
    $me = fuOfficer('lab', $this->lab->id);
    $colleague = fuOfficer('program', $this->program->id, false);
    $outsider = fuOfficer('lab', $this->otherLab->id, false);
    $mine = fuCheckpoint($this->lab, 7, now()->subDay());
    $foreign = fuCheckpoint($this->otherLab, 7, now()->subDay());

    $this->put("/admin/tindak-lanjut/{$mine->id}/pic", ['assigned_to' => $outsider->id])->assertSessionHasErrors('action');
    $this->put("/admin/tindak-lanjut/{$mine->id}/pic", ['assigned_to' => $colleague->id])->assertSessionHasNoErrors();
    expect($mine->fresh()->assigned_to)->toBe($colleague->id);

    $this->put("/admin/tindak-lanjut/{$foreign->id}/pic", ['assigned_to' => $me->id])->assertNotFound();
    expect($foreign->fresh()->assigned_to)->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'follow_up.assigned')->count())->toBe(1);

    $this->get('/admin/tindak-lanjut?mine=1')->assertInertia(fn (Assert $p) => $p->has('rows', 0));
});

it('menolak staf tanpa role petugas tindak lanjut', function () {
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id]);
    $this->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true])->get('/admin/tindak-lanjut')->assertForbidden();
});
