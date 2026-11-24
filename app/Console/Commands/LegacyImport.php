<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\LegacyImport\ImportBookings;
use App\Domain\LegacyImport\ImportCatalogAndRates;
use App\Domain\LegacyImport\ImportContent;
use App\Domain\LegacyImport\ImportContext;
use App\Domain\LegacyImport\ImportHotelsAndStaff;
use App\Domain\LegacyImport\ImportMembers;
use App\Domain\LegacyImport\ImportReport;
use App\Domain\LegacyImport\Reconciler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class LegacyImport extends Command
{
    protected $signature = 'legacy:import
        {--cutover= : Tanggal cutover (YYYY-MM-DD); menentukan jendela impor harga. Bawaan: hari ini}
        {--force : Jalankan juga di lingkungan produksi}';

    protected $description = 'Mengimpor data sistem lama ke skema baru dan membuat laporan rekonsiliasi. Boleh dijalankan berulang.';

    /** Tabel dan kolom lama yang dibaca impor. Diperiksa lebih dulu supaya kegagalan terjadi di awal. */
    private const array REQUIRED = [
        'hotel' => ['id', 'hotel_name', 'hotel_alias', 'link_url'],
        'country' => ['id', 'iso', 'nicename', 'phonecode'],
        'doku_account' => ['clinet_id', 'secret_key', 'expayed', 'fee'],
        'petugas' => ['id', 'email', 'id_position'],
        'posisi' => ['id_position', 'name_position'],
        'hak_akses' => ['id_position', 'super_admin'],
        'staf_hotel' => ['staf_id', 'hotel_id'],
        'member' => ['id', 'email', 'password', 'provider', 'id_sosial', 'subscribe'],
        'room_type' => ['id', 'hotel_id', 'name'],
        'rooms' => ['id_room', 'id_room_type', 'hotel_id', 'rooms_qty', 'sorting'],
        'rooms_price' => ['id_room', 'date', 'price', 'qty'],
        'extrabed' => ['hotel_id', 'price', 'qty'],
        'extrabed_price' => ['hotel_id', 'date', 'price', 'qty'],
        'reservasi' => ['id', 'kode_unik', 'id_member', 'payment_type', 'payment_status', 'transaction_id', 'total_price'],
        'overview' => ['hotel_id', 'title_en', 'title_indo', 'deskripsi_en', 'deskripsi_indo'],
        'home_conten' => ['hotel_id', 'title_galery_in', 'title_galery_en'],
        'slider_home' => ['id', 'hotel_id', 'title_en', 'title_indo'],
        'fasilitas' => ['id', 'hotel_id', 'name', 'desc', 'order'],
        'paket' => ['id', 'hotel_id', 'name', 'desc', 'order'],
        'promo' => ['id', 'hotel_id', 'name', 'desc', 'order'],
        'category_galery' => ['id', 'id_hotel', 'nama_category', 'sub_category'],
        'gallery' => ['id', 'id_category', 'name', 'desc', 'sort_order'],
        'event' => ['id_event', 'hotel_id', 'title', 'content', 'date_begining', 'date_end', 'id_petugas'],
        'reservasi_detail' => ['id', 'id_reservasi', 'id_room', 'date_checkin', 'date_checkout', 'qty_room', 'harga'],
    ];

    public function handle(): int
    {
        if ($this->getLaravel()->isProduction() && ! $this->option('force')) {
            $this->error('Impor menimpa data yang berasal dari sistem lama. Di produksi, jalankan dengan --force.');

            return self::FAILURE;
        }

        $cutover = $this->option('cutover');
        $context = new ImportContext(
            DB::connection('legacy'),
            DB::connection(),
            new ImportReport,
            $cutover === null ? CarbonImmutable::today() : CarbonImmutable::parse((string) $cutover)->startOfDay(),
        );

        if (! $this->legacyStructureIsComplete()) {
            return self::FAILURE;
        }

        $this->info('Mengimpor dengan tanggal cutover '.$context->cutover->toDateString().' …');

        try {
            // Satu transaksi: bila ada langkah yang gagal, tidak ada data setengah jadi yang tertinggal.
            DB::transaction(function () use ($context): void {
                foreach ([new ImportHotelsAndStaff, new ImportMembers, new ImportCatalogAndRates, new ImportBookings, new ImportContent] as $step) {
                    $this->line('  '.class_basename($step));
                    $step->run($context);
                }
            });
        } catch (Throwable $exception) {
            $this->error('Impor dibatalkan dan tidak ada yang disimpan: '.$this->safeMessage($exception));

            return self::FAILURE;
        }

        (new Reconciler)->run($context);

        $this->printReport($context->report);
        $path = $this->writeReport($context);
        $this->line("Laporan lengkap: {$path}");

        if (! $context->report->passed()) {
            $this->error('Rekonsiliasi TIDAK lolos: ada angka yang tidak cocok.');

            return self::FAILURE;
        }

        $this->info('Rekonsiliasi lolos: semua angka cocok.');

        return self::SUCCESS;
    }

    /**
     * Pesan error tanpa isi baris. Pesan bawaan error database memuat seluruh nilai yang sedang
     * ditulis, termasuk nama, email, dan telepon; itu tidak boleh sampai ke layar atau log.
     */
    private function safeMessage(Throwable $exception): string
    {
        if (! $exception instanceof QueryException) {
            return $exception::class.': '.$exception->getMessage();
        }

        preg_match('/(?:into|update|from)\s+`?(\w+)`?/i', $exception->getSql(), $table);
        preg_match('/SQLSTATE\[\w+\]: [^:]+/', $exception->getMessage(), $state);
        preg_match('/for column [`\w.]+/', $exception->getMessage(), $column);

        return trim(($state[0] ?? 'kesalahan database').' '.($column[0] ?? '').' (tabel '.($table[1] ?? 'tidak diketahui').')');
    }

    private function legacyStructureIsComplete(): bool
    {
        $schema = Schema::connection('legacy');
        $missing = [];

        foreach (self::REQUIRED as $table => $columns) {
            if (! $schema->hasTable($table)) {
                $missing[] = "tabel {$table}";

                continue;
            }

            foreach (array_diff($columns, $schema->getColumnListing($table)) as $column) {
                $missing[] = "kolom {$table}.{$column}";
            }
        }

        if ($missing !== []) {
            $this->error('Database lama tidak sesuai dengan yang diharapkan impor. Tidak ditemukan: '.implode(', ', $missing));

            return false;
        }

        return true;
    }

    private function printReport(ImportReport $report): void
    {
        $rows = [];

        foreach ($report->tables() as $table => $counts) {
            $rows[] = [$table, $counts['read'], $counts['written'], ''];

            foreach ($counts['skipped'] as $reason => $total) {
                $rows[] = ['', '', '', "{$total} × {$reason}"];
            }
        }

        $this->newLine();
        $this->table(['Tabel', 'Dibaca', 'Ditulis', 'Dilewati atau disesuaikan'], $rows);

        $this->table(['Perbandingan', 'Lama', 'Baru', ''], array_map(
            static fn (array $check): array => [$check['name'], $check['legacy'], $check['new'], $check['ok'] ? 'cocok' : 'BEDA'],
            $report->checks(),
        ));
    }

    /**
     * Laporan ditulis lewat disk local (storage/app/private), supaya tes bisa memalsukan disknya dan tidak meninggalkan
     * laporan di folder sungguhan.
     */
    private function writeReport(ImportContext $context): string
    {
        $disk = Storage::disk('local');
        $file = 'legacy-import/laporan-'.now()->format('Ymd-His').'.json';

        $disk->put($file, (string) json_encode([
            'ran_at' => now()->toIso8601String(),
            'cutover' => $context->cutover->toDateString(),
            'rates_window' => [$context->ratesFrom()->toDateString(), $context->ratesUntil()->toDateString()],
        ] + $context->report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $disk->path($file);
    }
}
