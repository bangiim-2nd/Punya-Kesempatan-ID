<?php

/**
 * E03 — consent versioned, append-only; follow_up terpisah dari service (§16, AC16).
 */

use App\Models\User;
use App\Modules\Identity\Events\ConsentWithdrawn;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Services\ConsentService;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->session = sessionFor($this->user);
});

it('memberi consent follow_up dengan versi notice, idempoten', function () {
    $payload = ['purpose' => 'follow_up', 'policy_version' => config('bukajalan.privacy_notice_version')];

    $this->postJson('/api/v1/me/consents', $payload, bffHeaders($this->session))->assertCreated();
    $this->postJson('/api/v1/me/consents', $payload, bffHeaders($this->session))->assertCreated();

    expect(Consent::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('menolak versi notice yang bukan versi berlaku', function () {
    $this->postJson('/api/v1/me/consents', ['purpose' => 'follow_up', 'policy_version' => 'lama'], bffHeaders($this->session))
        ->assertStatus(422);
});

it('tidak mengizinkan consent service lewat endpoint mandiri', function () {
    $this->postJson('/api/v1/me/consents', [
        'purpose' => 'service', 'policy_version' => config('bukajalan.privacy_notice_version'),
    ], bffHeaders($this->session))->assertStatus(422);
});

it('memberi service tidak menyiratkan follow_up', function () {
    app(ConsentService::class)->grant($this->user, 'service');

    expect(app(ConsentService::class)->hasActive($this->user, 'follow_up'))->toBeFalse();
});

it('mencabut follow_up, memicu event, dan pemberian ulang membuat baris baru', function () {
    Event::fake([ConsentWithdrawn::class]);
    $svc = app(ConsentService::class);
    $svc->grant($this->user, 'follow_up');

    $this->postJson('/api/v1/me/consents/follow_up/withdraw', [], bffHeaders($this->session))->assertOk();

    Event::assertDispatched(ConsentWithdrawn::class, fn ($e) => $e->userId === $this->user->id && $e->purpose === 'follow_up');
    expect($svc->hasActive($this->user, 'follow_up'))->toBeFalse();

    $svc->grant($this->user, 'follow_up');
    $rows = Consent::query()->where('user_id', $this->user->id)->orderBy('granted_at')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->withdrawn_at)->not->toBeNull()
        ->and($rows[1]->withdrawn_at)->toBeNull();

    $history = $this->getJson('/api/v1/me/consents', bffHeaders($this->session))->assertOk()->json('data');
    expect($history)->toHaveCount(2);
});

it('menolak pencabutan untuk purpose yang tidak dikelola mandiri', function () {
    $this->postJson('/api/v1/me/consents/service/withdraw', [], bffHeaders($this->session))->assertNotFound();
});

it('menjaga consent append-only di level model', function () {
    $consent = app(ConsentService::class)->grant($this->user, 'follow_up');

    expect(fn () => $consent->update(['policy_version' => 'diubah']))->toThrow(LogicException::class)
        ->and(fn () => $consent->delete())->toThrow(LogicException::class);

    $consent = $consent->fresh(); // buang perubahan yang ditolak di memori
    $consent->withdrawn_at = now();
    $consent->save();
    $consent->withdrawn_at = now()->addMinute();
    expect(fn () => $consent->save())->toThrow(LogicException::class);
});
