<?php

/**
 * E07-d — Opportunity Inventory, Issue & Action Log, Access & Privacy (§14).
 * AC10 (peluang terverifikasi), AC13 (scope + audit), §9/§10 (issue log tanpa identitas).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Identity\Support\Totp;
use App\Modules\Opportunity\Models\Opportunity;
use App\Support\Privacy\IdentifierDetector;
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
    $this->other = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
});

function odStaff(string $role, string $scopeType, ?string $scopeId, bool $act = true): User
{
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    if ($act) {
        test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);
    }

    return $u;
}

/** Aktifkan MFA untuk staf; kembalikan secret. */
function odMfa(User $u): string
{
    $secret = Totp::generateSecret();
    DB::table('staff_mfa')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $u->id, 'secret' => encrypt($secret, false), 'confirmed_at' => now()]);

    return $secret;
}

/** Kode step-up sekali pakai: kode pemulihan baru untuk staf (TOTP jam nyata hanya 3 langkah valid). */
function odCode(User $u): string
{
    $code = strtolower(Str::random(10));
    DB::table('staff_recovery_codes')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $u->id, 'code_hash' => hash('sha256', $code)]);

    return $code;
}

function odOpp(array $o = []): array
{
    return array_merge(['program_id' => test()->program->id, 'category' => 'skill', 'title' => 'Kelas data gratis',
        'source_url' => 'https://mitra.example/kelas', 'eligibility' => 'Usia 18–30', 'cost_info' => 'Gratis'], $o);
}

// ------------------------------------------------------------ peluang ----

it('editor membuat draf, mengajukan review; hanya program manager yang menerbitkan', function () {
    odStaff('content_editor', 'program', $this->program->id);
    $this->post('/admin/peluang', odOpp())->assertSessionHasNoErrors();
    $o = Opportunity::query()->firstOrFail();
    expect($o->status)->toBe('draft');

    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'in_review'])->assertSessionHasNoErrors();
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'published'])->assertForbidden();
    expect($o->fresh()->status)->toBe('in_review');

    odStaff('program_manager', 'program', $this->program->id);
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'published'])->assertSessionHasNoErrors();
    expect($o->fresh())->status->toBe('published')->last_verified_at->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'opportunity.status_changed')->count())->toBe(2);

    // Tampil di katalog peserta (AC10).
    expect(Opportunity::query()->promotable()->count())->toBe(1);
});

it('menolak publish tanpa syarat/biaya, sumber non-https, dan tenggat lewat', function () {
    odStaff('program_manager', 'program', $this->program->id);
    $this->post('/admin/peluang', odOpp(['source_url' => 'http://mitra.example']))->assertSessionHasErrors('source_url');
    $this->post('/admin/peluang', odOpp(['source_url' => 'javascript:alert(1)']))->assertSessionHasErrors('source_url');

    $this->post('/admin/peluang', odOpp(['eligibility' => null, 'cost_info' => null]))->assertSessionHasNoErrors();
    $o = Opportunity::query()->firstOrFail();
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'in_review']);
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'published'])->assertSessionHasErrors('action');

    $o->forceFill(['eligibility' => 'x', 'cost_info' => 'Gratis', 'deadline' => now('Asia/Jakarta')->subDay()->toDateString()])->save();
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'published'])->assertSessionHasErrors('action');
    expect($o->fresh()->status)->toBe('in_review');

    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'draft']);
    $this->post("/admin/peluang/{$o->id}/status", ['to' => 'published'])->assertSessionHasErrors('action'); // draft → published tidak boleh
});

it('mengubah peluang yang tayang mengembalikannya ke review', function () {
    odStaff('program_manager', 'program', $this->program->id);
    $o = Opportunity::query()->create(odOpp() + ['status' => 'published', 'last_verified_at' => now()]);

    $this->put("/admin/peluang/{$o->id}", odOpp(['title' => 'Judul baru']))->assertSessionHasNoErrors();
    expect($o->fresh()->status)->toBe('in_review')
        ->and(Opportunity::query()->promotable()->count())->toBe(0);
});

it('kurasi peluang ter-scope program', function () {
    odStaff('content_editor', 'program', $this->program->id);
    $foreign = Opportunity::query()->create(odOpp(['program_id' => $this->other->id]) + ['status' => 'draft']);

    $this->post('/admin/peluang', odOpp(['program_id' => $this->other->id]))->assertNotFound();
    $this->put("/admin/peluang/{$foreign->id}", odOpp())->assertNotFound();
    $this->get('/admin/peluang?program='.$this->other->id)
        ->assertInertia(fn (Assert $p) => $p->component('Opportunities')->where('filters.program', $this->program->id)->has('rows', 0));

    odStaff('facilitator', 'lab', $this->lab->id);
    $this->get('/admin/peluang')->assertForbidden();
});

// ---------------------------------------------------------- issue log ----

it('mendeteksi email, nomor HP, dan nomor identitas', function (string $text, ?string $type) {
    expect(IdentifierDetector::find($text))->toBe($type);
})->with([
    ['Peserta ani@contoh.id tidak bisa masuk', 'email'],
    ['Hubungi 0812-3456-7890', 'phone'],
    ['WA +62 812 3456 789', 'phone'],
    ['NIK 3201234567890001', 'long_number'],
    ['Tiga peserta lab karier kesulitan login Zoom pukul 09.15', null],
    ['Kuota 100 kursi, 2026', null],
]);

it('fasilitator mencatat isu di programnya; teks beridentitas ditolak; PIC harus staf program', function () {
    $fac = odStaff('facilitator', 'lab', $this->lab->id);
    $outsider = odStaff('program_manager', 'program', $this->other->id, false);

    $this->post('/admin/isu', ['program_id' => $this->program->id, 'issue_summary' => 'Peserta budi@contoh.id gagal login'])
        ->assertSessionHasErrors('issue_summary');
    $this->post('/admin/isu', ['program_id' => $this->program->id, 'issue_summary' => 'Audio putus', 'owner_id' => $outsider->id])
        ->assertSessionHasErrors('owner_id');
    $this->post('/admin/isu', ['program_id' => $this->program->id, 'issue_summary' => 'Audio putus di sesi 2',
        'proposed_action' => 'Siapkan host cadangan', 'owner_id' => $fac->id, 'due_date' => '2026-12-20'])->assertSessionHasNoErrors();

    $issue = DB::table('issue_logs')->first();
    expect($issue->owner_id)->toBe($fac->id)
        ->and(DB::table('audit_logs')->where('action', 'issue.created')->value('safe_metadata'))->not->toContain('Audio');

    $this->put("/admin/isu/{$issue->id}", ['issue_summary' => 'Audio putus di sesi 2', 'status' => 'done'])->assertSessionHasNoErrors();
    expect(DB::table('issue_logs')->value('status'))->toBe('done');

    $this->get('/admin/isu')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Issues')->has('rows', 1)->where('owners.0.name', $fac->name));
});

it('issue log program lain tidak dapat diakses', function () {
    odStaff('follow_up_officer', 'program', $this->program->id);
    $id = strtolower((string) Str::ulid());
    DB::table('issue_logs')->insert(['id' => $id, 'program_id' => $this->other->id, 'issue_summary' => 'x', 'status' => 'open']);

    $this->post('/admin/isu', ['program_id' => $this->other->id, 'issue_summary' => 'y'])->assertNotFound();
    $this->put("/admin/isu/{$id}", ['issue_summary' => 'z', 'status' => 'done'])->assertNotFound();
    expect(DB::table('issue_logs')->value('status'))->toBe('open');
});

// ------------------------------------------------------ akses & privasi ----

it('hanya super admin yang membuka Akses & Privasi', function () {
    odStaff('program_manager', 'program', $this->program->id);
    $this->get('/admin/akses')->assertForbidden();
    $this->post('/admin/akses/role', ['email' => 'x@example.test', 'name' => 'X', 'role' => 'super_admin', 'scope_type' => 'global'])->assertForbidden();
    expect(RoleAssignment::query()->where('role', 'super_admin')->count())->toBe(0);
});

it('super admin memberi role (undangan untuk akun baru) dan mencabutnya; diaudit', function () {
    $admin = odStaff('super_admin', 'global', null);
    $secret = odMfa($admin);

    $this->post('/admin/akses/role', ['email' => 'fas.baru@example.test', 'name' => 'Fas Baru', 'role' => 'facilitator', 'scope_type' => 'program', 'scope_id' => $this->program->id, 'code' => odCode($admin)])
        ->assertSessionHasErrors('role'); // matriks: fasilitator hanya scope lab
    $this->post('/admin/akses/role', ['email' => 'fas.baru@example.test', 'name' => 'Fas Baru', 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => strtolower((string) Str::ulid()), 'code' => odCode($admin)])
        ->assertSessionHasErrors('scope_id');
    $this->post('/admin/akses/role', ['email' => 'fas.baru@example.test', 'name' => 'Fas Baru', 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id, 'code' => odCode($admin)])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Role diberikan; undangan atur sandi dikirim.');

    $a = RoleAssignment::query()->where('role', 'facilitator')->firstOrFail();
    expect(DB::table('audit_logs')->where('action', 'role.assigned')->where('actor_id', $admin->id)->count())->toBe(1)
        ->and(DB::table('notification_outbox')->where('event_key', 'like', 'staff.invite:%')->count())->toBe(1);

    $this->get('/admin/akses')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Access')
        ->where('assignments', fn ($rows) => collect($rows)->contains('email', 'f***@example.test')));

    // Sesi staf yang kehilangan semua role dicabut.
    DB::table('sessions')->insert(['id' => 'sess-fas', 'user_id' => $a->user_id, 'payload' => '', 'last_activity' => time()]);
    $this->delete("/admin/akses/role/{$a->id}", ['code' => odCode($admin)])->assertSessionHasNoErrors();
    expect(RoleAssignment::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sess-fas')->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'role.revoked')->count())->toBe(1);
});

it('super admin terakhir tidak dapat dicabut', function () {
    $admin = odStaff('super_admin', 'global', null);
    $secret = odMfa($admin);
    $own = RoleAssignment::query()->where('user_id', $admin->id)->firstOrFail();

    $this->delete("/admin/akses/role/{$own->id}")->assertSessionHasErrors('code'); // tanpa step-up
    $this->delete("/admin/akses/role/{$own->id}", ['code' => odCode($admin)])->assertSessionHasErrors('action');
    expect(RoleAssignment::query()->whereKey($own->id)->exists())->toBeTrue();
});

it('reset MFA staf lain butuh kode MFA super admin; sesi target dicabut; tidak untuk diri sendiri', function () {
    $admin = odStaff('super_admin', 'global', null);
    $secret = Totp::generateSecret();
    DB::table('staff_mfa')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $admin->id, 'secret' => encrypt($secret, false), 'confirmed_at' => now()]);

    $target = odStaff('program_manager', 'program', $this->program->id, false);
    DB::table('staff_mfa')->insert(['id' => strtolower((string) Str::ulid()), 'user_id' => $target->id, 'secret' => encrypt(Totp::generateSecret(), false), 'confirmed_at' => now()]);
    DB::table('sessions')->insert(['id' => 'sess-pm', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

    $this->post("/admin/akses/mfa-reset/{$target->id}", ['code' => '000000'])->assertSessionHasErrors('code');
    expect(DB::table('staff_mfa')->where('user_id', $target->id)->exists())->toBeTrue();

    $this->post("/admin/akses/mfa-reset/{$admin->id}", ['code' => Totp::code($secret, Totp::step())])->assertSessionHasErrors('action');

    $this->post("/admin/akses/mfa-reset/{$target->id}", ['code' => Totp::code($secret, Totp::step() + 1)])->assertSessionHasNoErrors();
    expect(DB::table('staff_mfa')->where('user_id', $target->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sess-pm')->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'staff.mfa_reset')->where('resource_id', $target->id)->count())->toBe(1);
});
