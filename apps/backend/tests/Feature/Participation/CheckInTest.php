<?php

/**
 * Opportunity Check-In (asesmen sukarela, D2 §A, §12) + Opportunity Snapshot agregat (§15).
 */

use App\Models\User;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Identity\Models\RoleAssignment;
use App\Modules\Participation\Models\Assessment;
use App\Modules\Participation\Support\CheckInSchema;
use App\Modules\Registration\Models\Registration;
use Carbon\CarbonImmutable;
use Database\Seeders\BukaJalanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(BukaJalanSeeder::class);
    $productId = Product::query()->value('id');
    $this->program = Program::query()->create(['product_id' => $productId, 'slug' => '00', 'title' => 'BJ 00', 'status' => 'published', 'starts_at' => now()->addDays(3)]);
    $this->lab = Lab::query()->create(['program_id' => $this->program->id, 'code' => 'career', 'title' => 'Career', 'capacity' => 10, 'status' => 'open']);
    $this->user = User::factory()->create();
    $this->reg = Registration::query()->forceCreate(['user_id' => $this->user->id, 'program_id' => $this->program->id, 'lab_id' => $this->lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
    $this->token = sessionFor($this->user);
});

function ciAnswers(array $o = []): array
{
    return ['answers' => array_merge(['opportunity' => 'skill', 'barrier' => 'informasi', 'support' => ['mentor', 'pelatihan'], 'january_step' => 'Daftar satu kelas data'], $o)];
}

function ciPost(string $regId, array $payload, ?string $token = null)
{
    app('auth')->forgetGuards();

    return test()->postJson("/api/v1/me/registrations/{$regId}/assessments", $payload, bffHeaders($token ?? test()->token) + ['Idempotency-Key' => (string) Str::uuid()]);
}

it('menampilkan skema versi aktif dan menyimpan jawaban sukarela', function () {
    $this->getJson("/api/v1/me/registrations/{$this->reg->id}/assessment", bffHeaders($this->token))
        ->assertOk()->assertJsonPath('data.schema.version', CheckInSchema::VERSION)->assertJsonPath('data.answers', null);

    ciPost($this->reg->id, ciAnswers())->assertCreated()->assertJsonMissingPath('data.answers');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/me/registrations/{$this->reg->id}/assessment", bffHeaders($this->token))
        ->assertJsonPath('data.answers.opportunity', 'skill')->assertJsonPath('data.answers.support', ['mentor', 'pelatihan']);
});

it('memperbarui jawaban tanpa menimpa waktu kiriman pertama (KPI stabil)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00'));
    ciPost($this->reg->id, ciAnswers())->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00'));
    ciPost($this->reg->id, ciAnswers(['barrier' => 'biaya']))->assertOk();

    $a = Assessment::query()->sole();
    expect($a->submitted_at->toDateString())->toBe('2026-12-06')
        ->and($a->updated_at->toDateString())->toBe('2026-12-09')
        ->and($a->answers_json['barrier'])->toBe('biaya');
});

it('menolak jawaban di luar skema, dukungan > 3, kunci tak dikenal, dan teks beridentitas', function (array $override, string $field) {
    ciPost($this->reg->id, ciAnswers($override))->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    expect(Assessment::query()->count())->toBe(0);
})->with([
    'jalur tidak sah' => [['opportunity' => 'politik'], 'opportunity'],
    'hambatan tidak sah' => [['barrier' => 'agama'], 'barrier'],
    'dukungan > 3' => [['support' => ['mentor', 'pelatihan', 'rujukan', 'beasiswa']], 'support'],
    'dukungan kosong' => [['support' => []], 'support'],
    'nomor HP' => [['january_step' => 'Hubungi saya 0812-3456-7890'], 'january_step'],
    'field tambahan' => [['penghasilan' => '5jt'], 'answers'],
]);

it('hanya pemilik registrasi confirmed/waitlisted (AC06)', function () {
    $other = User::factory()->create();
    ciPost($this->reg->id, ciAnswers(), sessionFor($other))->assertNotFound();

    $this->reg->forceFill(['status' => 'cancelled'])->save();
    ciPost($this->reg->id, ciAnswers())->assertNotFound();

    $this->reg->forceFill(['status' => 'waitlisted'])->save();
    ciPost($this->reg->id, ciAnswers())->assertCreated();
});

it('menghitung KPI asesmen dan Opportunity Snapshot ter-supresi tanpa teks bebas', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    $pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);

    foreach (range(1, 7) as $i) {
        $u = User::factory()->create();
        $r = Registration::query()->forceCreate(['user_id' => $u->id, 'program_id' => $this->program->id, 'lab_id' => $this->lab->id, 'status' => 'confirmed', 'confirmed_at' => now()]);
        Assessment::query()->create(['registration_id' => $r->id, 'schema_version' => CheckInSchema::VERSION, 'submitted_at' => now(),
            'answers_json' => ['opportunity' => $i <= 6 ? 'skill' : 'career', 'barrier' => 'informasi', 'support' => ['mentor'], 'january_step' => "Rahasia langkah {$i}"]]);
    }

    // Snapshot memakai cut-off akhir bulan yang sudah lewat (anti-differencing) → lihat dari Januari.
    $this->travelTo(now()->addMonth()->startOfMonth()->addDays(2));
    $res = $this->actingAs($pm, 'staff')->withSession(['staff.mfa_passed' => true])->withoutVite()
        ->get('/admin/laporan?program='.$this->program->id)->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('snapshot.respondents', 7)
            ->where('snapshot.questions.0.key', 'opportunity')
            // career = 1 (kecil) disembunyikan; karena hanya satu sel kecil, sel terkecil berikutnya (skill) ikut disembunyikan
            ->where('snapshot.questions.0.options.0.value', null)   // career
            ->where('snapshot.questions.0.options.1.value', null)   // skill (supresi sekunder)
            ->where('snapshot.questions.1.options.0.value', 7));    // informasi
    expect($res->getContent())->not->toContain('Rahasia langkah');
});

it('menyembunyikan seluruh snapshot bila responden di bawah ambang', function () {
    config(['bukajalan.reporting.min_cell' => 5]);
    ciPost($this->reg->id, ciAnswers())->assertCreated();
    $pm = User::factory()->create();
    RoleAssignment::query()->create(['user_id' => $pm->id, 'role' => 'program_manager', 'scope_type' => 'program', 'scope_id' => $this->program->id]);

    $this->actingAs($pm, 'staff')->withSession(['staff.mfa_passed' => true])->withoutVite()
        ->get('/admin/laporan?program='.$this->program->id)
        ->assertInertia(fn (Assert $p) => $p->where('snapshot.respondents', null)->where('snapshot.questions.1.options.0.value', null));
    expect(DB::table('assessments')->count())->toBe(1);
});
