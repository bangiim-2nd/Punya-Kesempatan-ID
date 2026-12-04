<?php

/**
 * Outbox email — idempoten & dapat di-retry (AC15 dasar).
 */

use App\Models\User;
use App\Modules\Notification\Services\OutboxDispatcher;
use App\Modules\Notification\Services\OutboxWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('mengabaikan event_key ganda (idempoten)', function () {
    $user = User::factory()->create();
    $writer = app(OutboxWriter::class);

    expect($writer->enqueue($user, 'auth.login_link', 'evt-1'))->toBeTrue()
        ->and($writer->enqueue($user, 'auth.login_link', 'evt-1'))->toBeFalse()
        ->and(DB::table('notification_outbox')->count())->toBe(1);
});

it('menjadwalkan ulang dengan backoff saat pengiriman gagal, lalu gagal permanen', function () {
    config(['bukajalan.outbox.max_attempts' => 2]);
    Mail::shouldReceive('send')->andThrow(new RuntimeException('smtp down a@b.id'));
    $user = User::factory()->create();
    app(OutboxWriter::class)->enqueue($user, 'auth.login_link', 'evt-retry');
    $dispatcher = app(OutboxDispatcher::class);

    expect($dispatcher->dispatchDue())->toBe(['sent' => 0, 'failed' => 1]);
    $row = DB::table('notification_outbox')->first();
    expect($row->status)->toBe('pending')
        ->and($row->attempts)->toBe(1)
        ->and($row->last_error_code)->toBe('RuntimeException')
        ->and(strtotime($row->next_attempt_at))->toBeGreaterThan(time());

    // Belum jatuh tempo → tidak dicoba lagi.
    expect($dispatcher->dispatchDue())->toBe(['sent' => 0, 'failed' => 0]);

    $this->travel(10)->minutes();
    $dispatcher->dispatchDue();
    expect(DB::table('notification_outbox')->value('status'))->toBe('failed');

    // Operator dapat mengantrekan ulang (AC15).
    expect($dispatcher->retryFailed($row->id))->toBeTrue()
        ->and(DB::table('notification_outbox')->value('status'))->toBe('pending');
});

it('tidak mengirim ganda baris yang sudah diklaim', function () {
    Mail::fake();
    $user = User::factory()->create();
    app(OutboxWriter::class)->enqueue($user, 'auth.login_link', 'evt-once');

    app(OutboxDispatcher::class)->dispatchDue();
    app(OutboxDispatcher::class)->dispatchDue();

    Mail::assertSentCount(1);
});
