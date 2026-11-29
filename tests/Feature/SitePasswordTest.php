<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
 * Kata sandi situs di luar produksi (middleware RequireSitePassword, config site.access): staging yang memuat salinan
 * data produksi hanya terbuka dengan nama pengguna dan kata sandi yang benar lewat HTTP Basic, di semua host.
 */

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create();
});

function siteAccess(?string $user = 'tim', ?string $password = 'rahasia-staging'): void
{
    config(['site.access.user' => $user, 'site.access.password' => $password]);
}

/**
 * Header HTTP Basic untuk satu request saja.
 *
 * @return array<string, string>
 */
function siteAccessHeader(string $user, string $password): array
{
    return ['Authorization' => 'Basic '.base64_encode($user.':'.$password)];
}

function assertSitePasswordRequired(TestResponse $response): TestResponse
{
    return $response
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Basic realm="Dominic Groups", charset="UTF-8"')
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText('Situs ini memerlukan nama pengguna dan kata sandi.');
}

it('membuka situs tanpa kata sandi bila tidak diatur', function (): void {
    foreach ([null, ''] as $empty) {
        siteAccess($empty, $empty);

        $this->get('http://satu.dominicgroups.test/')->assertOk()->assertHeaderMissing('WWW-Authenticate');
    }
});

it('meminta kata sandi di situs grup, situs hotel, dan panel admin, sebelum hotel dicari dan sesi dibuka', function (): void {
    siteAccess();

    foreach (['http://dominicgroups.test/', 'http://satu.dominicgroups.test/', 'http://satu.dominicgroups.test/admin/login'] as $url) {
        assertSitePasswordRequired($this->get($url))->assertCookieMissing((string) config('session.cookie'));
    }

    // Host yang tidak dikenal juga ditanya kata sandi dulu, bukan dijawab 404 dari pencarian hotel.
    assertSitePasswordRequired($this->get('http://host-lain.test/'));

    // Staf yang sudah login di panel tetap harus melewati kata sandi situs.
    assertSitePasswordRequired($this->actingAs(Staff::factory()->create(), 'staff')->get('http://satu.dominicgroups.test/admin'));
});

it('membuka situs dengan nama pengguna dan kata sandi yang benar', function (): void {
    siteAccess();
    $header = siteAccessHeader('tim', 'rahasia-staging');

    $this->get('http://dominicgroups.test/', $header)->assertOk()->assertHeaderMissing('WWW-Authenticate');
    $this->get('http://satu.dominicgroups.test/', $header)->assertOk();
    $this->get('http://satu.dominicgroups.test/admin/login', $header)->assertOk();
});

it('menolak nama pengguna atau kata sandi yang salah', function (): void {
    siteAccess();

    foreach ([['tim', 'salah'], ['orang-lain', 'rahasia-staging'], ['', 'rahasia-staging'], ['tim', ''], ['TIM', 'rahasia-staging']] as [$user, $password]) {
        assertSitePasswordRequired($this->get('http://satu.dominicgroups.test/', siteAccessHeader($user, $password)));
    }
});

it('menolak semua request bila hanya salah satu isian yang terisi', function (): void {
    foreach ([['tim', null], ['tim', ''], [null, 'rahasia-staging'], ['', 'rahasia-staging']] as [$user, $password]) {
        siteAccess($user, $password);

        assertSitePasswordRequired($this->get('http://satu.dominicgroups.test/'));
        // Isian yang kosong tidak bisa dicocokkan dengan nilai kosong.
        assertSitePasswordRequired($this->get('http://satu.dominicgroups.test/', siteAccessHeader((string) $user, (string) $password)));
    }
});

it('tidak meminta kata sandi untuk /up dan notifikasi Doku', function (): void {
    siteAccess();
    useDokuSandbox();
    Notification::fake();
    $payment = pendingDokuPayment(roomFor($this->hotel), 650_000);

    $this->get('http://satu.dominicgroups.test/up')->assertOk()->assertHeaderMissing('WWW-Authenticate');

    postDokuNotification((string) json_encode(dokuStatusBody((string) $payment->invoice_number, 650_000)))
        ->assertOk()
        ->assertHeaderMissing('WWW-Authenticate');
    expect($payment->fresh()?->status)->toBe(PaymentStatus::Paid);
});

it('tidak pernah meminta kata sandi di produksi', function (): void {
    $this->app['env'] = 'production';

    foreach ([['tim', 'rahasia-staging'], ['tim', null]] as [$user, $password]) {
        siteAccess($user, $password);

        $this->get('http://satu.dominicgroups.test/')->assertOk()->assertHeaderMissing('WWW-Authenticate');
    }
});
