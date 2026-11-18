<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            HotelSeeder::class,
            LoyaltyTierSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([
                DevStaffSeeder::class,
                DevMemberSeeder::class,
                DevPromoCodeSeeder::class,
            ]);
        }
    }
}
