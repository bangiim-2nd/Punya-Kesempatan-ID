<?php

/**
 * E03 — log tidak memuat email/token (§16, review privacy E01 #9).
 */

use App\Support\Logging\RedactLogTap;
use App\Support\Logging\RedactSensitiveData;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;

it('menyamarkan email, token, dan kunci sensitif', function () {
    $token = str_repeat('aB3', 21).'x';
    $record = new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'test',
        level: Level::Info,
        message: "login peserta@example.test via https://portal.test/verifikasi-email?t={$token}",
        context: ['email' => 'x@y.id', 'password' => 'rahasia', 'nested' => ['session_token' => 'abc', 'note' => "token {$token}"], 'count' => 3],
    );

    $out = (new RedactSensitiveData)($record);

    expect($out->message)->not->toContain('peserta@example.test')->not->toContain($token)
        ->and($out->context['email'])->toBe('[REDACTED]')
        ->and($out->context['password'])->toBe('[REDACTED]')
        ->and($out->context['nested']['session_token'])->toBe('[REDACTED]')
        ->and($out->context['nested']['note'])->not->toContain($token)
        ->and($out->context['count'])->toBe(3);
});

it('memasang redaksi pada semua channel file/stream', function () {
    foreach (['single', 'daily', 'stderr', 'syslog', 'errorlog'] as $channel) {
        expect(config("logging.channels.{$channel}.tap"))->toContain(RedactLogTap::class);
    }
});

it('menerapkan redaksi pada channel nyata', function () {
    // Channel bernama (tap dibaca dari config, sama seperti channel produksi).
    config(['logging.channels.bj_redact_probe' => [
        'driver' => 'monolog', 'handler' => TestHandler::class, 'tap' => [RedactLogTap::class],
    ]]);
    $logger = Log::channel('bj_redact_probe');

    $logger->warning('gagal kirim ke a@b.id');

    $handler = $logger->getLogger()->getHandlers()[0];
    expect($handler)->toBeInstanceOf(TestHandler::class)
        ->and($handler->getRecords()[0]->message)->toBe('gagal kirim ke [REDACTED]');
});

it('melaporkan QueryException tanpa SQL atau binding', function () {
    Log::spy();

    report(new QueryException('mysql', 'insert into users (email) values (?)', ['bocor@example.test'], new PDOException('Duplicate entry')));

    Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
        return $message === 'database.query_failed'
            && ! str_contains(json_encode($context), 'bocor@example.test')
            && ! str_contains(json_encode($context), 'insert into');
    });
});
