<?php

/**
 * E07-b — operasi Admin Center (§14): Kehadiran, Review, Program & Lab, Registrasi.
 * Fokus: scope role (AC13), stempel Connect hanya dari fasilitator ter-scope (AC07),
 * verifikasi petugas (AC08), kapasitas → promosi waitlist (AC04), joining info https (AC05),
 * audit tampilan data pribadi.
 */

use App\Models\User;
use App\Modules\ActionPlan\Models\ActionPlan;
use App\Modules\ActionPlan\Models\ProgressUpdate;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published', 'starts_at' => now()->addDays(3)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 2, 'status' => 'open']);
    $this->otherProgram = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $this->otherLab = Lab::query()->create(['program_id' => $this->otherProgram->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 10, 'status' => 'open']);
});

function staffAs(string $role, string $scopeType, ?string $scopeId): User
{
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
    test()->actingAs($u, 'staff')->withSession(['staff.mfa_passed' => true]);

    return $u;
}

function participantIn(Lab $lab, string $status = 'confirmed', array $user = []): Registration
{
    $u = User::factory()->create($user);
    $reg = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => $status,
        'confirmed_at' => $status === 'confirmed' ? now() : null, 'waitlisted_at' => $status === 'waitlisted' ? now() : null]);
    if ($status === 'confirmed') {
        Passport::query()->create(['registration_id' => $reg->id, 'status' => 'active']);
    }

    return $reg;
}

function connectStamps(): int
{
    return DB::table('passport_stamps')->join('mission_definitions', 'mission_definitions.id', '=', 'passport_stamps.mission_definition_id')
        ->where('mission_definitions.code', 'connect')->whereNull('revoked_at')->count();
}

// ---------------------------------------------------------- akses dasar ----

it('menolak role tanpa scope operasional (super admin tidak otomatis melihat data peserta)', function (string $path) {
    staffAs('super_admin', 'global', null);
    $this->get($path)->assertForbidden();
})->with(['/admin/kehadiran', '/admin/review', '/admin/program', '/admin/registrasi']);

it('mewajibkan MFA untuk menu operasi', function () {
    $u = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $u->id, 'role' => 'facilitator', 'scope_type' => 'lab', 'scope_id' => $this->lab->id]);
    $this->actingAs($u, 'staff')->get('/admin/kehadiran')->assertRedirect('/admin/mfa');
});

// ------------------------------------------------------------- kehadiran ----

it('fasilitator melihat roster lab-nya saja, tanpa email, dan tampilan diaudit', function () {
    staffAs('facilitator', 'lab', $this->lab->id);
    participantIn($this->lab, 'confirmed', ['name' => 'Ani', 'email' => 'ani@example.test']);
    participantIn($this->lab, 'waitlisted', ['name' => 'Budi']);
    participantIn($this->otherLab, 'confirmed', ['name' => 'Citra']);

    $res = $this->get('/admin/kehadiran')->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertInertia(fn (Assert $p) => $p->component('Attendance')->has('roster', 1)->where('roster.0.name', 'Ani')->has('labs', 1));
    expect($res->getContent())->not->toContain('ani@example.test')
        ->and(DB::table('audit_logs')->where('action', 'pii.viewed')->count())->toBe(1);

    // Parameter lab di luar scope diabaikan (kembali ke lab sendiri).
    $this->get('/admin/kehadiran?lab='.$this->otherLab->id)
        ->assertInertia(fn (Assert $p) => $p->where('activeLab', $this->lab->id)->where('roster.0.name', 'Ani'));
});

it('fasilitator mencatat hadir lalu mengonfirmasi Connect; stempel terbit sekali', function () {
    staffAs('facilitator', 'lab', $this->lab->id);
    $reg = participantIn($this->lab);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended'])->assertRedirect();
    expect(connectStamps())->toBe(0);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended', 'confirm_connect' => true])->assertRedirect();
    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'completed', 'confirm_connect' => true])->assertRedirect();
    expect(connectStamps())->toBe(1)
        ->and(DB::table('attendance')->where('registration_id', $reg->id)->value('status'))->toBe('completed');
});

it('menolak Connect untuk peserta tidak hadir dengan pesan, bukan error server', function () {
    staffAs('facilitator', 'lab', $this->lab->id);
    $reg = participantIn($this->lab);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'absent', 'confirm_connect' => true])
        ->assertRedirect()->assertSessionHasErrors('action');
    expect(connectStamps())->toBe(0);
});

it('fasilitator tidak dapat mencatat kehadiran di lab lain', function () {
    staffAs('facilitator', 'lab', $this->lab->id);
    $reg = participantIn($this->otherLab);

    $this->post('/admin/kehadiran', ['registration_id' => $reg->id, 'status' => 'attended', 'confirm_connect' => true])->assertForbidden();
    expect(connectStamps())->toBe(0)->and(DB::table('attendance')->count())->toBe(0);
});

// ---------------------------------------------------------------- review ----

function doneReport(Registration $reg): ProgressUpdate
{
    $passport = Passport::query()->where('registration_id', $reg->id)->firstOrFail();
    $plan = ActionPlan::query()->forceCreate(['passport_id' => $passport->id, 'version' => 1, 'goal' => 'Portofolio', 'action' => 'Satu karya',
        'status' => 'active', 'progress_status' => 'self_reported_done']);

    return ProgressUpdate::query()->forceCreate(['action_plan_id' => $plan->id, 'reporter_id' => $reg->user_id, 'reported_status' => 'self_reported_done', 'submitted_at' => now()]);
}

it('petugas melihat antrean lab ter-scope saja lalu memverifikasi', function () {
    staffAs('follow_up_officer', 'program', $this->program->id);
    $mine = doneReport(participantIn($this->lab, 'confirmed', ['name' => 'Ani']));
    doneReport(participantIn($this->otherLab, 'confirmed', ['name' => 'Citra']));

    $this->get('/admin/review')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Review')->has('queue', 1)->where('queue.0.name', 'Ani'));

    $this->post('/admin/review', ['progress_update_id' => $mine->id, 'decision' => 'verified'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ActionPlan::query()->find($mine->action_plan_id)->progress_status)->toBe('verified');

    $this->get('/admin/review')->assertInertia(fn (Assert $p) => $p->has('queue', 0));
});

it('keputusan perlu revisi wajib memakai kode alasan terstruktur', function () {
    staffAs('follow_up_officer', 'lab', $this->lab->id);
    $u = doneReport(participantIn($this->lab));

    $this->post('/admin/review', ['progress_update_id' => $u->id, 'decision' => 'needs_revision'])->assertSessionHasErrors('reason_code');
    $this->post('/admin/review', ['progress_update_id' => $u->id, 'decision' => 'needs_revision', 'reason_code' => 'bebas'])->assertSessionHasErrors('reason_code');
    $this->post('/admin/review', ['progress_update_id' => $u->id, 'decision' => 'needs_revision', 'reason_code' => 'bukti_kurang', 'note' => 'Tambahkan tautan karya'])
        ->assertSessionHasNoErrors();

    expect(DB::table('verifications')->value('reason'))->toBe('Bukti/keterangan belum cukup — Tambahkan tautan karya');
});

it('petugas tidak dapat memutuskan laporan di luar scope', function () {
    staffAs('follow_up_officer', 'lab', $this->lab->id);
    $u = doneReport(participantIn($this->otherLab));

    $this->post('/admin/review', ['progress_update_id' => $u->id, 'decision' => 'verified'])->assertForbidden();
    expect(DB::table('verifications')->count())->toBe(0);
});

// --------------------------------------------------------- program & lab ----

it('program manager hanya melihat dan mengubah program ter-scope', function () {
    staffAs('program_manager', 'program', $this->program->id);

    $this->get('/admin/program')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Programs')->has('programs', 1)->where('programs.0.slug', '00'));

    $this->put('/admin/program/'.$this->otherProgram->id, ['status' => 'closed'])->assertNotFound();
    $this->put('/admin/lab/'.$this->otherLab->id, ['capacity' => 1, 'status' => 'closed'])->assertNotFound();
    expect($this->otherProgram->fresh()->status)->toBe('published');
});

it('menaikkan kapasitas lab mempromosikan daftar tunggu FIFO dan diaudit', function () {
    staffAs('program_manager', 'program', $this->program->id);
    participantIn($this->lab);
    participantIn($this->lab);
    $first = participantIn($this->lab, 'waitlisted');
    $this->travel(1)->minutes();
    $second = participantIn($this->lab, 'waitlisted');

    $this->put('/admin/lab/'.$this->lab->id, ['capacity' => 3, 'status' => 'open'])->assertRedirect()->assertSessionHasNoErrors();

    expect($first->fresh()->status)->toBe('confirmed')
        ->and($second->fresh()->status)->toBe('waitlisted')
        ->and(DB::table('audit_logs')->where('action', 'lab.updated')->count())->toBe(1);
});

it('menolak kapasitas di bawah jumlah peserta terkonfirmasi', function () {
    staffAs('program_manager', 'program', $this->program->id);
    participantIn($this->lab);
    participantIn($this->lab);

    $this->put('/admin/lab/'.$this->lab->id, ['capacity' => 1, 'status' => 'open'])->assertSessionHasErrors('capacity');
    expect($this->lab->fresh()->capacity)->toBe(2);
});

it('link Zoom wajib https, disimpan terenkripsi, dan tidak masuk audit', function () {
    staffAs('program_manager', 'program', $this->program->id);
    $base = ['status' => 'published', 'release_joining_info' => true];

    $this->put('/admin/program/'.$this->program->id, $base + ['joining_info' => 'http://zoom.example/j/1'])->assertSessionHasErrors('joining_info');
    $this->put('/admin/program/'.$this->program->id, $base + ['joining_info' => 'javascript:alert(1)'])->assertSessionHasErrors('joining_info');

    $this->put('/admin/program/'.$this->program->id, $base + ['joining_info' => 'https://zoom.example/j/123?pwd=rahasia'])->assertSessionHasNoErrors();

    $p = $this->program->fresh();
    expect($p->joining_info)->toBe('https://zoom.example/j/123?pwd=rahasia')
        ->and($p->joining_info_released_at)->not->toBeNull()
        ->and(DB::table('programs')->where('id', $p->id)->value('joining_info'))->not->toContain('zoom.example')
        ->and(DB::table('audit_logs')->where('safe_metadata', 'like', '%zoom%')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'program.updated')->pluck('safe_metadata')->implode(' '))->toContain('joining_info');
});

it('jendela pendaftaran dibaca sebagai WIB', function () {
    staffAs('program_manager', 'program', $this->program->id);
    $this->put('/admin/program/'.$this->program->id, ['status' => 'published', 'registration_opens_at' => '2026-12-10T09:00', 'registration_closes_at' => '2026-12-20T17:00'])
        ->assertSessionHasNoErrors();

    expect($this->program->fresh()->registration_opens_at->utc()->toIso8601ZuluString())->toBe('2026-12-10T02:00:00Z');
});

// ------------------------------------------------------------- registrasi ----

it('daftar registrasi menyamarkan email, ter-scope, dan diaudit', function () {
    staffAs('program_manager', 'program', $this->program->id);
    participantIn($this->lab, 'confirmed', ['name' => 'Ani', 'email' => 'ani.lengkap@example.test']);
    participantIn($this->otherLab, 'confirmed', ['name' => 'Citra']);

    $res = $this->get('/admin/registrasi?program='.$this->otherProgram->id)->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Registrations')->has('rows', 1)
            ->where('rows.0.email', 'a***@example.test')->where('filters.program', $this->program->id));

    expect($res->getContent())->not->toContain('ani.lengkap@')
        ->and(DB::table('audit_logs')->where('action', 'pii.viewed')->count())->toBe(1);
});
