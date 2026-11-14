<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data acuan negara untuk pemasangan tanpa impor data lama. ID-nya sama dengan sistem lama,
 * jadi seeder ini dan perintah legacy:import menghasilkan baris yang sama dan aman dijalankan keduanya.
 */
class CountrySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        /** @var list<array{int, string, string|null, string, string}> $countries */
        $countries = require __DIR__.'/data/countries.php';

        DB::table('countries')->upsert(array_map(static fn (array $country): array => [
            'id' => $country[0],
            'iso2' => $country[1],
            'iso3' => $country[2],
            'name' => $country[3],
            'phone_code' => $country[4],
            'created_at' => $now,
            'updated_at' => $now,
        ], $countries), ['id'], ['iso2', 'iso3', 'name', 'phone_code', 'updated_at']);
    }
}
