<?php

/** E05 — Opportunity Hub (AC10): filter benar; draft/expired tidak dipromosikan; sumber & syarat terlihat. */

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Opportunity\Models\Opportunity;
use App\Modules\Opportunity\Models\Partner;
use Database\Seeders\BukaJalanSeeder;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $this->program = Program::query()->create([
        'product_id' => Product::query()->value('id'), 'slug' => '00', 'title' => 'Buka Jalan 00', 'status' => 'published',
    ]);
});

function opp(Program $program, array $attrs = []): Opportunity
{
    return Opportunity::query()->create(array_merge([
        'program_id' => $program->id, 'category' => 'career', 'title' => 'Peluang '.uniqid(),
        'eligibility' => 'Usia 18+', 'cost_info' => 'Gratis', 'source_url' => 'https://sumber.example/peluang',
        'status' => 'published', 'pic' => 'Nama Staf Mitra',
    ], $attrs));
}

it('hanya menampilkan peluang published dan belum lewat tenggat (AC10)', function () {
    opp($this->program, ['title' => 'Tampil']);
    opp($this->program, ['title' => 'Tenggat hari ini', 'deadline' => now('Asia/Jakarta')->toDateString()]);
    opp($this->program, ['title' => 'Draft', 'status' => 'draft']);
    opp($this->program, ['title' => 'Review', 'status' => 'in_review']);
    opp($this->program, ['title' => 'Status expired', 'status' => 'expired']);
    opp($this->program, ['title' => 'Lewat tenggat', 'deadline' => now('Asia/Jakarta')->subDay()->toDateString()]);

    $titles = $this->getJson('/api/v1/programs/00/opportunities')->assertOk()->json('data.*.title');

    expect($titles)->toEqualCanonicalizing(['Tampil', 'Tenggat hari ini']);
});

it('memfilter per kategori dengan benar (AC10)', function () {
    opp($this->program, ['category' => 'career', 'title' => 'K']);
    opp($this->program, ['category' => 'skill', 'title' => 'S']);
    opp($this->program, ['category' => 'business', 'title' => 'U']);

    expect($this->getJson('/api/v1/programs/00/opportunities?category=skill')->json('data.*.title'))->toBe(['S'])
        ->and($this->getJson('/api/v1/programs/00/opportunities')->json('data'))->toHaveCount(3);
    $this->getJson('/api/v1/programs/00/opportunities?category=politik')->assertStatus(422);
});

it('selalu menyertakan sumber dan syarat, tanpa field internal (AC10)', function () {
    $partner = Partner::query()->create(['name' => 'Mitra Resmi', 'official_url' => 'https://mitra.example', 'verification_status' => 'verified']);
    opp($this->program, ['partner_id' => $partner->id, 'deadline' => '2030-01-31', 'quota' => 20]);

    $row = $this->getJson('/api/v1/programs/00/opportunities')->json('data.0');

    expect($row)->toMatchArray([
        'source_url' => 'https://sumber.example/peluang',
        'eligibility' => 'Usia 18+',
        'cost_info' => 'Gratis',
        'deadline' => '2030-01-31',
        'partner' => ['name' => 'Mitra Resmi', 'official_url' => 'https://mitra.example', 'verified' => true],
    ])->and($row)->not->toHaveKeys(['pic', 'status', 'program_id', 'reviewer_id']);
});

it('menyembunyikan katalog program yang tidak published', function () {
    $this->program->forceFill(['status' => 'draft'])->save();
    opp($this->program);

    $this->getJson('/api/v1/programs/00/opportunities')->assertNotFound();
});
