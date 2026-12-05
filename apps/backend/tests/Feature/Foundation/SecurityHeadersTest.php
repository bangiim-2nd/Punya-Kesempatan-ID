<?php

/**
 * E08-a — header keamanan Admin Center (§16, ADR-017).
 */
beforeEach(fn () => $this->withoutVite());

it('tidak mengirim HSTS sebelum diaktifkan', function () {
    config(['bukajalan.hsts' => false]);
    $this->get('https://localhost/admin/masuk')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});

it('mengirim HSTS hanya lewat HTTPS bila BJ_HSTS aktif', function () {
    config(['bukajalan.hsts' => true]);

    $this->get('https://localhost/admin/masuk')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    $this->get('http://localhost/admin/masuk')->assertHeaderMissing('Strict-Transport-Security');
});

it('memasang CSP ketat Admin Center di production', function () {
    app()->detectEnvironment(fn () => 'production');
    $csp = $this->get('/admin/masuk')->headers->get('Content-Security-Policy');
    app()->detectEnvironment(fn () => 'testing');

    expect($csp)->toContain("script-src 'self'")->toContain("frame-ancestors 'none'")->not->toContain('unsafe-eval');
});
