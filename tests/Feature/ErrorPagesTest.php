<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;

it('menampilkan halaman 404 berbahasa Indonesia tanpa bergantung pada hotel', function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);

    // Host tidak dikenal: hotel tidak pernah ditentukan.
    $this->get('http://lain.dominicgroups.test/')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan');

    $this->get('/alamat-yang-tidak-ada')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan');
});

it('menampilkan halaman 403 saat staf membuka hotel yang bukan tugasnya', function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);

    $this->actingAs(Staff::factory()->create(), 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => Hotel::factory()->create()->id])
        ->assertForbidden()
        ->assertSee('Akses ditolak');
});
