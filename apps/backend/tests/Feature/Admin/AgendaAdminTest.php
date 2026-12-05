<?php

/**
 * Agenda program oleh program manager (§14, AC01): CRUD ter-scope, waktu WIB, audit,
 * tampil di katalog publik.
 */

use App\Models\User;
use App\Modules\Catalog\Models\AgendaItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published']);
    $this->other = Program::query()->create(['product_id' => $productId, 'slug' => '01', 'title' => 'BJ 01', 'status' => 'published']);
    $pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);
    $this->actingAs($pm, 'staff')->withSession(['staff.mfa_passed' => true]);
});

it('membuat, mengubah, dan menghapus agenda dengan waktu WIB; diaudit', function () {
    $this->post("/admin/program/{$this->program->id}/agenda", ['title' => 'Opportunity Check-In', 'starts_at' => '2026-12-19T09:00',
        'duration_minutes' => 10, 'confirmation_status' => 'tentative', 'sort_order' => 1])->assertSessionHasNoErrors();

    $item = AgendaItem::query()->sole();
    expect($item->starts_at->utc()->toIso8601ZuluString())->toBe('2026-12-19T02:00:00Z');

    $this->get('/admin/program')->assertInertia(fn (Assert $p) => $p->where('programs.0.agenda.0.title', 'Opportunity Check-In'));

    $this->put("/admin/agenda/{$item->id}", ['title' => 'Opportunity Check-In', 'starts_at' => '2026-12-19T09:00', 'duration_minutes' => 15,
        'confirmation_status' => 'confirmed', 'sort_order' => 1])->assertSessionHasNoErrors();
    expect($item->fresh())->confirmation_status->toBe('confirmed')->duration_minutes->toBe(15);

    $this->delete("/admin/agenda/{$item->id}")->assertSessionHasNoErrors();
    expect(AgendaItem::query()->count())->toBe(0)
        ->and(DB::table('audit_logs')->whereIn('action', ['agenda.created', 'agenda.updated', 'agenda.deleted'])->count())->toBe(4);
});

it('menolak input tidak valid dan agenda program lain', function () {
    $this->post("/admin/program/{$this->program->id}/agenda", ['title' => '', 'confirmation_status' => 'resmi'])
        ->assertSessionHasErrors(['title', 'confirmation_status']);
    $this->post("/admin/program/{$this->other->id}/agenda", ['title' => 'X', 'confirmation_status' => 'tentative'])->assertNotFound();

    $foreign = AgendaItem::query()->create(['program_id' => $this->other->id, 'title' => 'Asing', 'confirmation_status' => 'tentative']);
    $this->put("/admin/agenda/{$foreign->id}", ['title' => 'Ubah', 'confirmation_status' => 'confirmed'])->assertNotFound();
    $this->delete("/admin/agenda/{$foreign->id}")->assertNotFound();
    expect($foreign->fresh()->title)->toBe('Asing');
});
