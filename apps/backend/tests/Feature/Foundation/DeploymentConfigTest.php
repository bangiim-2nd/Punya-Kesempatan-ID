<?php

/** Fail-fast konfigurasi staging/production (Blueprint §16, review privacy E01). */

use App\Providers\AppServiceProvider;

function bootProviderAs(string $env, array $config): void
{
    app()->detectEnvironment(fn () => $env);
    config($config);
    (new AppServiceProvider(app()))->boot();
}

$safe = [
    'app.debug' => false,
    'logging.default' => 'stack',
    'logging.channels.stack.level' => 'warning',
    'mail.default' => 'smtp',
    'session.secure' => true,
    'session.encrypt' => true,
    'bukajalan.bff_service_secret' => str_repeat('s', 40),
];

it('menerima konfigurasi production yang aman', function () use ($safe) {
    bootProviderAs('production', $safe);
    expect(true)->toBeTrue();
});

it('menolak production dengan konfigurasi berbahaya', function (array $override) use ($safe) {
    bootProviderAs('production', array_merge($safe, $override));
})->with([
    'debug aktif' => [['app.debug' => true]],
    'mail log' => [['mail.default' => 'log']],
    'cookie tidak secure' => [['session.secure' => false]],
    'session tidak terenkripsi' => [['session.encrypt' => false]],
    'secret placeholder' => [['bukajalan.bff_service_secret' => 'change-me-min-32-chars-xxxxxxxxxxxxx']],
    'secret pendek' => [['bukajalan.bff_service_secret' => 'pendek']],
])->throws(RuntimeException::class, 'Konfigurasi deployment tidak aman');

it('tidak memblokir environment local/testing', function () {
    bootProviderAs('local', ['app.debug' => true, 'mail.default' => 'log']);
    expect(true)->toBeTrue();
});
