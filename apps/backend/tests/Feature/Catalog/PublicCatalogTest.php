<?php

/**
 * E02 — AC01: Pengunjung melihat agenda dan lab yang dipublikasikan;
 * draft dan link privat tidak terekspos.
 */

use App\Modules\Catalog\Models\AgendaItem;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use Database\Seeders\BukaJalanSeeder;
use Database\Seeders\DemoProgramSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $this->product = Product::query()->where('slug', 'buka-jalan')->firstOrFail();
});

function makeProgram(string $slug, string $status, array $attrs = []): Program
{
    return Program::query()->create(array_merge([
        'product_id' => test()->product->id,
        'slug' => $slug,
        'title' => "Program {$slug}",
        'status' => $status,
    ], $attrs));
}

it('menampilkan program published dengan field publik saja', function () {
    makeProgram('00', 'published', [
        'tagline' => 'What’s your next step?',
        'joining_info' => 'https://zoom.example/j/rahasia',
        'joining_info_released_at' => now(),
    ]);

    $res = $this->getJson('/api/v1/programs/00')->assertOk();

    $res->assertJsonPath('data.slug', '00')
        ->assertJsonPath('data.product', 'buka-jalan')
        ->assertJsonPath('data.is_demo', true)
        ->assertJsonPath('data.registration.state', 'not_open')
        ->assertJsonMissingPath('data.joining_info')
        ->assertJsonMissingPath('data.joining_info_released_at')
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.status');

    expect($res->getContent())->not->toContain('zoom.example');
});

it('menyimpan joining_info terenkripsi di database', function () {
    makeProgram('00', 'published', ['joining_info' => 'https://zoom.example/j/rahasia']);

    expect(DB::table('programs')->value('joining_info'))->not->toContain('zoom.example');
});

it('menyembunyikan program yang tidak published dengan 404 generik', function (string $status) {
    makeProgram('rahasia', $status);

    foreach (['', '/labs', '/agenda'] as $suffix) {
        $this->getJson("/api/v1/programs/rahasia{$suffix}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonStructure(['error' => ['code', 'message', 'fields', 'request_id']]);
    }
})->with(['draft', 'closed', 'archived']);

it('mengembalikan 404 identik untuk slug yang tidak ada dan program draft', function () {
    makeProgram('draft-x', 'draft');

    $missing = $this->getJson('/api/v1/programs/tidak-ada')->json('error');
    $draft = $this->getJson('/api/v1/programs/draft-x')->json('error');

    expect([$missing['code'], $missing['message']])->toBe([$draft['code'], $draft['message']]);
});

it('hanya menampilkan lab non-draft, tanpa kapasitas angka', function () {
    $program = makeProgram('00', 'published');
    Lab::query()->create(['program_id' => $program->id, 'code' => 'career', 'title' => 'Career Lab', 'capacity' => 30, 'status' => 'open', 'sort_order' => 1]);
    Lab::query()->create(['program_id' => $program->id, 'code' => 'skill', 'title' => 'Skill Lab', 'capacity' => 30, 'status' => 'full', 'sort_order' => 2]);
    Lab::query()->create(['program_id' => $program->id, 'code' => 'creator', 'title' => 'Creator Lab', 'capacity' => 30, 'status' => 'draft', 'sort_order' => 3]);

    $res = $this->getJson('/api/v1/programs/00/labs')->assertOk();

    expect($res->json('data.*.code'))->toBe(['career', 'skill'])
        ->and($res->json('data.1.availability'))->toBe('full')
        ->and($res->json('data.0'))->not->toHaveKey('capacity');
});

it('mengurutkan agenda program published', function () {
    $program = makeProgram('00', 'published');
    AgendaItem::query()->create(['program_id' => $program->id, 'title' => 'Kedua', 'sort_order' => 2]);
    AgendaItem::query()->create(['program_id' => $program->id, 'title' => 'Pertama', 'sort_order' => 1]);

    $this->getJson('/api/v1/programs/00/agenda')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Pertama')
        ->assertJsonPath('data.1.title', 'Kedua');
});

it('menghitung status pendaftaran dari jendela waktu', function () {
    makeProgram('buka', 'published', ['registration_opens_at' => now()->subDay(), 'registration_closes_at' => now()->addDay()]);
    makeProgram('tutup', 'published', ['registration_opens_at' => now()->subDays(3), 'registration_closes_at' => now()->subDay()]);

    $this->getJson('/api/v1/programs/buka')->assertJsonPath('data.registration.state', 'open');
    $this->getJson('/api/v1/programs/tutup')->assertJsonPath('data.registration.state', 'closed');
});

it('hanya mengenal produk buka-jalan', function () {
    $this->getJson('/api/v1/products/buka-jalan')->assertOk()->assertJsonPath('data.slug', 'buka-jalan');
    $this->getJson('/api/v1/products/produk-lain')->assertNotFound();
});

it('memantulkan X-Request-Id yang aman dan mengganti yang tidak aman', function () {
    $this->getJson('/api/v1/products/buka-jalan', ['X-Request-Id' => 'bff-1234abcd'])
        ->assertHeader('X-Request-Id', 'bff-1234abcd');

    $id = $this->getJson('/api/v1/products/tidak-ada', ['X-Request-Id' => "<script>\n"])
        ->assertNotFound()
        ->json('error.request_id');

    expect($id)->toMatch('/^[0-9a-f-]{36}$/');
});

it('memuat konten draft program 00 dari seeder demo (bukan production)', function () {
    $this->seed(DemoProgramSeeder::class);
    $this->seed(DemoProgramSeeder::class); // idempoten

    $this->getJson('/api/v1/programs/00')
        ->assertOk()
        ->assertJsonPath('data.starts_at', '2026-12-19T12:30:00Z')
        ->assertJsonPath('data.schedule_status', 'tentative')
        ->assertJsonPath('data.is_demo', true);

    expect($this->getJson('/api/v1/programs/00/labs')->json('data.*.code'))->toBe(['career', 'skill', 'creator'])
        ->and($this->getJson('/api/v1/programs/00/agenda')->json('data'))->toHaveCount(7);
});
