<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Seeder;

/**
 * Lima hotel dengan ID dan kode yang sama dengan sistem lama, untuk pengembangan lokal.
 * Di staging dan produksi, data hotel berasal dari perintah impor (Fase 2), bukan dari seeder ini. Di staging, host
 * staging dijadikan domain utama dengan perintah hotels:staging-domains.
 *
 * Host lokal memakai akhiran .localhost, yang oleh browser diarahkan ke komputer sendiri
 * tanpa perlu mengubah berkas hosts.
 */
class HotelSeeder extends Seeder
{
    public function run(): void
    {
        $hotels = [
            1 => ['DM', 'Dominic Hotel Purwokerto', ['dominic'], true],
            2 => ['COR', 'Cor Hotel Purwokerto', ['cor'], true],
            3 => ['NS', 'NS Hotel Cilacap', ['ns'], false],
            4 => ['ROSALIA', 'Rosalia Hotel Baturaden', ['rosalia'], false],
            5 => ['VIENA', 'Viena Hotel', ['viena', 'fina'], false],
        ];

        foreach ($hotels as $id => [$code, $name, $subdomains, $offersPickup]) {
            $hotel = Hotel::query()->updateOrCreate(['id' => $id], [
                'code' => $code,
                'name' => $name,
                'offers_pickup' => $offersPickup,
                'is_active' => true,
            ]);

            // Bila data lama sudah diimpor, domain produksinya ikut ada. Di lokal, domain .localhost
            // yang dijadikan utama, supaya tautan antarhotel tidak mengarah ke situs produksi.
            $hotel->domains()->where('host', 'not like', '%.localhost')->update(['is_primary' => false]);

            foreach ($subdomains as $index => $subdomain) {
                $hotel->domains()->updateOrCreate(
                    ['host' => $subdomain.'.localhost'],
                    ['is_primary' => $index === 0],
                );
            }
        }
    }
}
