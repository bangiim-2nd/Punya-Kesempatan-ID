<?php

/**
 * E03 — RBAC ter-scope, deny by default (Blueprint §9; dasar AC13).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use Database\Seeders\BukaJalanSeeder;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');

    $this->programA = Program::query()->create(['product_id' => $productId, 'slug' => 'a', 'title' => 'A', 'status' => 'published']);
    $this->programB = Program::query()->create(['product_id' => $productId, 'slug' => 'b', 'title' => 'B', 'status' => 'published']);
    $this->labA = Lab::query()->create(['program_id' => $this->programA->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10]);
    $this->labA2 = Lab::query()->create(['program_id' => $this->programA->id, 'code' => 'skill', 'title' => 'Skill', 'capacity' => 10]);
    $this->labB = Lab::query()->create(['program_id' => $this->programB->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10]);
});

function assign(User $user, string $role, string $scopeType, ?string $scopeId = null): void
{
    RoleAssignment::query()->create(['user_id' => $user->id, 'role' => $role, 'scope_type' => $scopeType, 'scope_id' => $scopeId]);
}

it('menolak secara default bila tidak ada penugasan', function () {
    $user = User::factory()->create();

    expect($user->hasRoleScoped('facilitator', 'lab', $this->labA->id))->toBeFalse()
        ->and($user->hasRoleForLab('facilitator', $this->labA))->toBeFalse();
});

it('membatasi fasilitator pada lab yang ditugaskan saja', function () {
    $user = User::factory()->create();
    assign($user, 'facilitator', 'lab', $this->labA->id);

    expect($user->hasRoleForLab('facilitator', $this->labA))->toBeTrue()
        ->and($user->hasRoleForLab('facilitator', $this->labA2))->toBeFalse()
        ->and($user->hasRoleForLab('facilitator', $this->labB))->toBeFalse();
});

it('memberi petugas follow-up ber-scope program akses ke lab di program itu saja', function () {
    $user = User::factory()->create();
    assign($user, 'follow_up_officer', 'program', $this->programA->id);

    expect($user->hasRoleForLab('follow_up_officer', $this->labA2))->toBeTrue()
        ->and($user->hasRoleForLab('follow_up_officer', $this->labB))->toBeFalse()
        ->and($user->hasRoleScoped('follow_up_officer', 'program', $this->programB->id))->toBeFalse();
});

it('tidak memberi Super Admin role lain secara otomatis', function () {
    $user = User::factory()->create();
    assign($user, 'super_admin', 'global');

    expect($user->hasRoleScoped('super_admin', 'global'))->toBeTrue()
        ->and($user->hasRoleScoped('program_manager', 'program', $this->programA->id))->toBeFalse()
        ->and($user->hasRoleForLab('facilitator', $this->labA))->toBeFalse();
});

it('menolak pemeriksaan scope program/lab tanpa id', function () {
    $user = User::factory()->create();
    assign($user, 'program_manager', 'program', $this->programA->id);

    expect($user->hasRoleScoped('program_manager', 'program', null))->toBeFalse();
});

it('tidak membuat peserta biasa memiliki role staf', function () {
    $session = sessionFor(User::factory()->create());

    // Endpoint peserta tidak pernah mengekspos role.
    expect($this->getJson('/api/v1/me', bffHeaders($session))->json('data'))->not->toHaveKey('roles');
});

it('mengambil program induk dari DB, bukan dari atribut lab yang dimanipulasi', function () {
    $user = User::factory()->create();
    assign($user, 'follow_up_officer', 'program', $this->programA->id);

    $tampered = $this->labB->replicate();
    $tampered->id = $this->labB->id;
    $tampered->program_id = $this->programA->id; // dipalsukan di memori

    expect($user->hasRoleForLab('follow_up_officer', $tampered))->toBeFalse();
});
