<?php

/**
 * Passport & Progress admin (§14, AC07, AC13): status stempel ter-scope, pencabutan beralasan,
 * tidak ada pemberian stempel manual.
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Passport\Actions\StampIssuer;
use App\Modules\Passport\Models\Passport;
use App\Modules\Registration\Models\Registration;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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
    $pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);
    $this->actingAs($pm, 'staff')->withSession(['staff.mfa_passed' => true]);
});

function paPassportWithExplore(Lab $lab, array $user = []): Passport
{
    $u = User::factory()->create($user);
    $r = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $lab->program_id, 'lab_id' => $lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    $p = Passport::query()->create(['registration_id' => $r->id, 'status' => 'active']);
    app(StampIssuer::class)->award($p->id, 'explore', 'path_selection', strtolower((string) Str::ulid()));

    return $p;
}

it('menampilkan status stempel paspor ter-scope tanpa email dan diaudit', function () {
    paPassportWithExplore($this->lab, ['name' => 'Ani', 'email' => 'ani.rahasia@example.test']);
    paPassportWithExplore($this->otherLab, ['name' => 'Citra']);

    $res = $this->get('/admin/paspor')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Passports')
        ->has('rows', 1)->where('rows.0.name', 'Ani')
        ->where('rows.0.stamps.0.code', 'explore')->where('rows.0.stamps.0.revoked', false)
        ->where('rows.0.stamps.1.awarded_at', null));
    expect($res->getContent())->not->toContain('ani.rahasia@')->not->toContain('Citra')
        ->and(DB::table('audit_logs')->where('action', 'pii.viewed')->count())->toBe(1);

    $this->get('/admin/paspor?stamp=connect')->assertInertia(fn (Assert $p) => $p->has('rows', 0));
});

it('mencabut stempel dengan alasan sah; di luar scope ditolak', function () {
    $mine = paPassportWithExplore($this->lab);
    $foreign = paPassportWithExplore($this->otherLab);
    $stamp = DB::table('passport_stamps')->where('passport_id', $mine->id)->value('id');
    $foreignStamp = DB::table('passport_stamps')->where('passport_id', $foreign->id)->value('id');

    $this->post("/admin/paspor/stempel/{$stamp}/cabut", ['reason_code' => 'bebas'])->assertSessionHasErrors('reason_code');
    $this->post("/admin/paspor/stempel/{$stamp}/cabut", ['reason_code' => 'issued_in_error'])->assertSessionHasNoErrors();
    $this->post("/admin/paspor/stempel/{$foreignStamp}/cabut", ['reason_code' => 'issued_in_error'])->assertForbidden();

    expect(DB::table('passport_stamps')->where('id', $stamp)->value('revoked_at'))->not->toBeNull()
        ->and(DB::table('passport_stamps')->where('id', $foreignStamp)->value('revoked_at'))->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'stamp.revoked')->count())->toBe(1);
});

it('tidak menyediakan route untuk memberi stempel secara manual (AC07)', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_contains($u, 'stempel'));
    expect($routes->filter(fn ($u) => ! str_ends_with($u, '/cabut'))->values()->all())->toBe([]);
});
