<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Member\Member;
use Illuminate\Database\Seeder;

/**
 * Akun member untuk pengembangan lokal saja. DatabaseSeeder hanya memanggilnya di lingkungan "local".
 * Member hasil impor adalah data tamu sungguhan, jadi jangan dipakai untuk mencoba login.
 *
 * Login lokal, keduanya dengan password "password":
 * - member@dominic.test: password dengan hash baru;
 * - member.lama@dominic.test: hanya punya MD5 seperti member dari sistem lama. Hash-nya diganti saat login
 *   pertama; jalankan seeder ini lagi untuk mengembalikannya.
 */
class DevMemberSeeder extends Seeder
{
    public function run(): void
    {
        Member::query()->updateOrCreate(
            ['email' => 'member@dominic.test'],
            ['first_name' => 'Member', 'last_name' => 'Lokal', 'password' => 'password', 'legacy_password' => null, 'email_verified_at' => now()],
        );

        Member::query()->updateOrCreate(
            ['email' => 'member.lama@dominic.test'],
            ['first_name' => 'Member', 'last_name' => 'Lama', 'password' => null, 'legacy_password' => md5('password'), 'email_verified_at' => now()],
        );
    }
}
