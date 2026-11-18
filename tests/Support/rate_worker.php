<?php

/*
 * Pekerja uji konkurensi perubahan tarif (tests/Concurrency/BookingConcurrencyTest.php). Menyiapkan Laravel, menulis
 * "ready", menunggu berkas mulai supaya semua pekerja mulai bersamaan, lalu mengubah harga dan/atau jatah setiap malam
 * dalam rentang dan menulis hasilnya sebagai JSON.
 *
 * Argumen: lembar tarif ("room:ID kamar" atau "extrabed:ID hotel"), id staf, tanggal awal, tanggal akhir (ikut diubah),
 * harga dan jatah ("-" bila tidak diubah), berkas mulai.
 */

declare(strict_types=1);

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\NightlyRates;
use App\Domain\Inventory\RateSheets;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $target, $staffId, $from, $to, $price, $allotment, $startFile] = $argv;

[$kind, $ownerId] = explode(':', $target, 2);
$sheets = $app->make(RateSheets::class);
$sheet = $kind === 'extrabed'
    ? $sheets->extrabeds(Hotel::query()->findOrFail((int) $ownerId))
    : $sheets->room(Room::query()->findOrFail((int) $ownerId));
$staff = Staff::query()->findOrFail((int) $staffId);
$nights = array_map(fn ($day): CarbonImmutable => CarbonImmutable::instance($day), iterator_to_array(CarbonPeriod::create($from, $to), false));
$rates = $app->make(NightlyRates::class);

fwrite(STDOUT, "ready\n");

$deadline = microtime(true) + 30;
while (! file_exists($startFile) && microtime(true) < $deadline) {
    usleep(1000);
}

try {
    $update = $rates->apply($sheet, $nights, $price === '-' ? null : (int) $price, $allotment === '-' ? null : (int) $allotment, $staff);
    $result = ['result' => 'updated', 'changed' => $update->changed, 'unchanged' => $update->unchanged, 'below_sold' => $update->belowSold];
} catch (QueryException $exception) {
    // Hanya kode galatnya, misalnya 40001 untuk deadlock; pesannya memuat SQL lengkap.
    $result = ['result' => 'error', 'sqlstate' => (string) $exception->getCode()];
}

fwrite(STDOUT, (string) json_encode($result));
