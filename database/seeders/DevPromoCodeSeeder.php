<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoDiscountType;
use Illuminate\Database\Seeder;

/**
 * Kode promo untuk mencoba checkout di lokal, sampai staf bisa membuat kode lewat panel admin (Fase 6).
 * DatabaseSeeder hanya memanggilnya di lingkungan "local".
 *
 * - HEMAT50: potongan Rp50.000, semua hotel;
 * - DISKON10: potongan 10%, paling banyak Rp100.000, untuk pesanan minimal Rp500.000.
 */
class DevPromoCodeSeeder extends Seeder
{
    public function run(): void
    {
        $period = ['starts_on' => '2026-01-01', 'ends_on' => '2027-12-31', 'is_active' => true];

        PromoCode::query()->updateOrCreate(['code' => 'HEMAT50'], $period + [
            'description' => 'Kode uji lokal: potongan Rp50.000',
            'discount_type' => PromoDiscountType::Fixed,
            'discount_value' => 50_000,
            'per_member_limit' => 1,
        ]);

        PromoCode::query()->updateOrCreate(['code' => 'DISKON10'], $period + [
            'description' => 'Kode uji lokal: potongan 10%, paling banyak Rp100.000',
            'discount_type' => PromoDiscountType::Percent,
            'discount_value' => 10,
            'max_discount' => 100_000,
            'min_spend' => 500_000,
            'per_member_limit' => 1,
        ]);
    }
}
