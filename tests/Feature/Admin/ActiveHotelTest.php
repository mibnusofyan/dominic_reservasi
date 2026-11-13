<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
});

it('memakai hotel pertama yang ditugaskan sebagai hotel aktif', function (): void {
    Hotel::factory()->create(['name' => 'Hotel Lain']);
    $assigned = Hotel::factory()->create(['name' => 'Hotel Tugas']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach($assigned);

    $this->actingAs($staff, 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('Hotel Tugas')
        ->assertDontSee('Hotel Lain');
});

it('mengganti hotel aktif ke hotel lain yang ditugaskan', function (): void {
    $first = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $second = Hotel::factory()->create(['name' => 'Hotel Dua']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach([$first->id, $second->id]);

    $this->actingAs($staff, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $second->id])
        ->assertRedirect(route('admin.dashboard'));

    $this->get('/admin')->assertSee('Anda sedang mengelola')->assertSeeInOrder(['mengelola', 'Hotel Dua']);
});

it('menolak penggantian ke hotel yang tidak ditugaskan', function (): void {
    $assigned = Hotel::factory()->create(['name' => 'Hotel Tugas']);
    $other = Hotel::factory()->create(['name' => 'Hotel Lain']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach($assigned);

    $this->actingAs($staff, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $other->id])
        ->assertForbidden();

    $this->get('/admin')->assertSeeInOrder(['mengelola', 'Hotel Tugas']);
});

it('membolehkan super admin membuka semua hotel aktif', function (): void {
    Hotel::factory()->create(['name' => 'Hotel Satu']);
    $second = Hotel::factory()->create(['name' => 'Hotel Dua']);
    Hotel::factory()->inactive()->create(['name' => 'Hotel Tutup']);

    $admin = Staff::factory()->superAdmin()->create();

    $this->actingAs($admin, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $second->id])
        ->assertRedirect(route('admin.dashboard'));

    $this->get('/admin')
        ->assertSee('Hotel Satu')
        ->assertSeeInOrder(['mengelola', 'Hotel Dua'])
        ->assertDontSee('Hotel Tutup');
});

it('memberi tahu staf yang belum ditugaskan ke hotel mana pun', function (): void {
    Hotel::factory()->create();

    $this->actingAs(Staff::factory()->create(), 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('belum ditugaskan ke hotel mana pun');
});
