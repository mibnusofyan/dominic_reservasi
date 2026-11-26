<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;

/*
 * Atribut cookie sesi dan XSRF-TOKEN. Tanpa SESSION_SECURE_COOKIE (di tes dipatok kosong lewat phpunit.xml), atribut
 * Secure mengikuti skema request: menyala lewat HTTPS, termasuk HTTPS yang terbaca dari Cloudflare lewat proxy yang
 * dipercaya. Di produksi nilainya true (RUNBOOK-CUTOVER.md §2.2).
 */

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();
});

it('memberi cookie sesi dan XSRF-TOKEN atribut Secure hanya lewat HTTPS', function (): void {
    $http = $this->get('http://satu.dominicgroups.test/')->assertOk();
    $https = $this->get('https://satu.dominicgroups.test/')->assertOk();

    foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
        expect($http->getCookie($name, decrypt: false)?->isSecure())->toBeFalse($name)
            ->and($https->getCookie($name, decrypt: false)?->isSecure())->toBeTrue($name)
            ->and($https->getCookie($name, decrypt: false)?->getSameSite())->toBe('lax');
    }

    // Cookie sesi tidak terbaca JavaScript; XSRF-TOKEN memang dibuat untuk dibaca JavaScript.
    expect($https->getCookie(config('session.cookie'), decrypt: false)?->isHttpOnly())->toBeTrue();
});

it('memberi atribut Secure lewat HTTPS yang terbaca dari Cloudflare', function (): void {
    config(['trustedproxy.proxies' => config('trustedproxy.cloudflare')]);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_X_FORWARDED_PROTO' => 'https'])
        ->get('http://satu.dominicgroups.test/')
        ->assertOk();

    expect($response->getCookie(config('session.cookie'), decrypt: false)?->isSecure())->toBeTrue();
});

it('selalu memberi atribut Secure bila SESSION_SECURE_COOKIE=true, seperti di produksi', function (): void {
    config(['session.secure' => true]);

    $response = $this->get('http://satu.dominicgroups.test/')->assertOk();

    expect($response->getCookie(config('session.cookie'), decrypt: false)?->isSecure())->toBeTrue();
});
