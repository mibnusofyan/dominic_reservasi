<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Hal yang dibagi antar langkah impor: koneksi ke database lama dan baru, laporan,
 * tanggal cutover, dan peta ID member lama ke akun utamanya.
 */
final class ImportContext
{
    /** Status lama yang masih memegang kamar; sama artinya dengan BookingStatus::holdingInventory(). */
    public const array LEGACY_HOLDING_STATUSES = ['Pending', 'Berhasil', 'Berhasil - Unsettled'];

    public const array LEGACY_PAID_STATUSES = ['Berhasil', 'Berhasil - Unsettled'];

    /** Jumlah malam yang dianggap wajar untuk satu detail booking lama. */
    public const int MAX_NIGHTS = 60;

    /**
     * ID member lama → ID akun utama setelah email ganda digabung.
     *
     * @var array<int, int>
     */
    public array $memberMap = [];

    public function __construct(
        public readonly ConnectionInterface $legacy,
        public readonly ConnectionInterface $target,
        public readonly ImportReport $report,
        public readonly CarbonImmutable $cutover,
    ) {}

    /** Awal jendela impor harga: 12 bulan sebelum cutover. */
    public function ratesFrom(): CarbonImmutable
    {
        return $this->cutover->subMonths(12)->startOfDay();
    }

    /** Akhir jendela impor harga. Tanggal sesudahnya di data lama adalah isian massal sampai tahun 2050. */
    public function ratesUntil(): CarbonImmutable
    {
        return $this->cutover->addMonths(36)->startOfDay();
    }
}
