<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Staff\Staff;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Akun staf untuk pengembangan lokal saja. DatabaseSeeder hanya memanggilnya di lingkungan
 * "local"; di staging dan produksi, staf berasal dari perintah impor dan mengatur password sendiri.
 *
 * Login lokal: admin@dominic.test (super admin) dan staf@dominic.test (hanya hotel 1 dan 2, dengan
 * hak booking, kamar, dan hotel), keduanya dengan password "password".
 */
class DevStaffSeeder extends Seeder
{
    public function run(): void
    {
        Role::findOrCreate(Staff::SUPER_ADMIN, 'staff');

        $admin = Staff::query()->updateOrCreate(
            ['email' => 'admin@dominic.test'],
            ['first_name' => 'Admin', 'last_name' => 'Lokal', 'password' => 'password', 'is_active' => true],
        );
        $admin->syncRoles([Staff::SUPER_ADMIN]);

        $staff = Staff::query()->updateOrCreate(
            ['email' => 'staf@dominic.test'],
            ['first_name' => 'Staf', 'last_name' => 'Lokal', 'password' => 'password', 'is_active' => true],
        );
        $staff->hotels()->sync([1, 2]);

        // Staf biasa dengan hak booking, kamar, dan hotel (konten beranda), untuk mencoba modulnya dan batas hotel (TL-07)
        // tanpa hak super admin.
        Permission::findOrCreate('bookings.manage', 'staff');
        Permission::findOrCreate('rooms.manage', 'staff');
        $permissions = ['bookings.manage', 'rooms.manage', 'hotels.manage', 'facilities.manage', 'packages.manage', 'promos.manage', 'events.manage', 'gallery.manage', 'members.manage'];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'staff');
        }
        Role::findOrCreate('staf-hotel', 'staff')->syncPermissions($permissions);
        $staff->syncRoles(['staf-hotel']);
    }
}
