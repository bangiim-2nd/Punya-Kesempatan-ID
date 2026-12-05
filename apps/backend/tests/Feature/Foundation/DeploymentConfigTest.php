<?php

/** Fail-fast konfigurasi deployment (Blueprint §16, review privacy E01 & E03 B5). */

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
    'logging.channels.stack.driver' => 'stack',
    'logging.channels.stack.channels' => ['single'],
    'logging.channels.single.level' => 'warning',
    'mail.default' => 'smtp',
    'session.secure' => true,
    'session.encrypt' => true,
    'bukajalan.bff_service_secret' => str_repeat('s', 40),
    'bukajalan.portal_url' => 'https://punyakesempatan.id',
    'app.url' => 'https://admin.punyakesempatan.id',
    'session.driver' => 'database',
    'bukajalan.backup.key' => 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=',
];

it('menerima konfigurasi production yang aman', function () use ($safe) {
    bootProviderAs('production', $safe);
    expect(true)->toBeTrue();
});

it('menolak konfigurasi berbahaya', function (array $override) use ($safe) {
    bootProviderAs('production', array_merge($safe, $override));
})->with([
    'debug aktif' => [['app.debug' => true]],
    'log debug di dalam stack' => [['logging.channels.single.level' => 'debug']],
    'mail log' => [['mail.default' => 'log']],
    'cookie tidak secure' => [['session.secure' => false]],
    'session tidak terenkripsi' => [['session.encrypt' => false]],
    'secret placeholder' => [['bukajalan.bff_service_secret' => 'change-me-min-32-chars-xxxxxxxxxxxxx']],
    'secret test publik' => [['bukajalan.bff_service_secret' => 'test-bff-secret-0123456789abcdef0123']],
    'secret CI publik' => [['bukajalan.bff_service_secret' => 'ci-bff-secret-0123456789abcdef0123456789']],
    'secret pendek' => [['bukajalan.bff_service_secret' => 'pendek']],
    'portal http' => [['bukajalan.portal_url' => 'http://localhost:3000']],
    'APP_URL http (link undangan staf)' => [['app.url' => 'http://admin.punyakesempatan.id']],
    'session driver bukan database' => [['session.driver' => 'file']],
    'kunci backup kosong' => [['bukajalan.backup.key' => null]],
])->throws(RuntimeException::class, 'Konfigurasi deployment tidak aman');

it('memeriksa nama environment tak terduga, bukan hanya production/staging', function (string $env) use ($safe) {
    bootProviderAs($env, array_merge($safe, ['mail.default' => 'log']));
})->with(['prod', 'demo', 'staging'])->throws(RuntimeException::class);

it('tidak memblokir environment local/testing', function (string $env) {
    bootProviderAs($env, ['app.debug' => true, 'mail.default' => 'log']);
    expect(true)->toBeTrue();
})->with(['local', 'testing']);
