<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Promotion\LoyaltyTier;
use Illuminate\Database\Seeder;

/**
 * Tingkat diskon tamu berulang dengan angka sementara yang ditetapkan tim pada 13 November 2026: potongan 5% setelah
 * 3 kali menginap lunas (MATRIKS-FITUR.md A.7). Angka akhir menunggu hotel; karena berupa data, menggantinya tidak
 * memerlukan rilis. Seeder ini tidak menimpa tingkat yang sudah ada.
 *
 * Di luar lokal tingkat ini dibuat nonaktif, karena aturan diskon diluncurkan nonaktif sampai hotel mengonfirmasi
 * angkanya (A.7). Super admin menyalakannya di panel admin (Diskon tamu berulang). Di lokal aktif, supaya mudah dicoba.
 */
class LoyaltyTierSeeder extends Seeder
{
    public function run(): void
    {
        LoyaltyTier::query()->firstOrCreate(
            ['min_paid_stays' => 3],
            ['discount_percent' => 5, 'max_discount' => null, 'is_active' => app()->environment('local')],
        );
    }
}
