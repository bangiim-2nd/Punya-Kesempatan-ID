<?php

/**
 * Registrasi lanjutan untuk program manager (§14): pembatalan beralasan, posisi & promosi
 * waitlist (AC04 FIFO), ekspor terbatas tanpa email (AC13), scope & audit.
 */

use App\Models\User;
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
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published', 'starts_at' => now()->addMinutes(30)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 1, 'status' => 'open']);
    $other = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $this->otherLab = Lab::query()->create(['program_id' => $other->id, 'code' => 'career', 'title' => 'Career 01', 'capacity' => 1, 'status' => 'open']);
    $pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);
    $this->actingAs($pm, 'staff')->withSession(['staff.mfa_passed' => true]);
});

function raReg(Lab $lab, string $status, int $minutesAgo = 0, array $user = []): Registration
{
    $u = User::factory()->create($user);
    $r = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => $status,
        'confirmed_at' => $status === 'confirmed' ? now() : null, 'waitlisted_at' => $status === 'waitlisted' ? now()->subMinutes($minutesAgo) : null]);
    if ($status === 'confirmed') {
        Passport::query()->create(['registration_id' => $r->id, 'status' => 'active']);
    }

    return $r;
}

it('membatalkan dengan alasan terstruktur meski lewat batas waktu peserta, lalu mempromosikan waitlist FIFO', function () {
    config(['bukajalan.registration.cancel_cutoff_minutes' => 60, 'bukajalan.registration.auto_promote_waitlist' => true]);
    $confirmed = raReg($this->lab, 'confirmed');
    $first = raReg($this->lab, 'waitlisted', 30);
    $second = raReg($this->lab, 'waitlisted', 10);

    $this->post("/admin/registrasi/{$confirmed->id}/batal", ['reason_code' => 'bebas'])->assertSessionHasErrors('reason_code');
    $this->post("/admin/registrasi/{$confirmed->id}/batal", ['reason_code' => 'duplikat'])->assertSessionHasNoErrors();

    expect($confirmed->fresh()->status)->toBe('cancelled')
        ->and($first->fresh()->status)->toBe('confirmed')
        ->and($second->fresh()->status)->toBe('waitlisted')
        ->and(DB::table('audit_logs')->where('action', 'registration.cancelled_by_staff')->value('safe_metadata'))->toContain('duplikat');
});

it('menampilkan posisi waitlist dan mempromosikan manual hanya untuk program tayang', function () {
    raReg($this->lab, 'confirmed');
    $first = raReg($this->lab, 'waitlisted', 30);
    $second = raReg($this->lab, 'waitlisted', 10);

    $this->get('/admin/registrasi?status=waitlisted')->assertInertia(fn (Assert $p) => $p->component('Registrations')
        ->where('rows.0.id', $first->id)->where('rows.0.waitlist_position', 1)->where('rows.1.waitlist_position', 2)
        ->where("waitlistByLab.{$this->lab->id}", 2));

    $this->lab->forceFill(['capacity' => 2])->save();
    $this->post("/admin/lab/{$this->lab->id}/promosi")->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('confirmed')->and($second->fresh()->status)->toBe('waitlisted');

    $this->program->forceFill(['status' => 'closed'])->save();
    $this->lab->forceFill(['capacity' => 3])->save();
    $this->post("/admin/lab/{$this->lab->id}/promosi")->assertSessionHasErrors('action');
    expect($second->fresh()->status)->toBe('waitlisted');
});

it('menolak aksi di luar scope program', function () {
    $foreign = raReg($this->otherLab, 'confirmed');

    $this->post("/admin/registrasi/{$foreign->id}/batal", ['reason_code' => 'duplikat'])->assertNotFound();
    $this->post("/admin/lab/{$this->otherLab->id}/promosi")->assertNotFound();
    expect($foreign->fresh()->status)->toBe('confirmed');
});

it('mengekspor CSV tanpa email, aman dari formula injection, dan diaudit', function () {
    raReg($this->lab, 'confirmed', 0, ['name' => '=HYPERLINK("x")', 'email' => 'rahasia.sekali@example.test']);
    raReg($this->otherLab, 'confirmed', 0, ['name' => 'Peserta Lain']);

    $res = $this->get('/admin/registrasi/ekspor')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $res->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->not->toContain('rahasia.sekali')->not->toContain('@example.test')->not->toContain('Peserta Lain')
        ->and($res->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::table('audit_logs')->where('action', 'registration.exported')->count())->toBe(1);
});
