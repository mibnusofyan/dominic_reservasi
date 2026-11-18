<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Uji konkurensi dengan proses PHP sungguhan (RANCANGAN-SKEMA.md §3.5; syarat selesai Fase 5). Beberapa pekerja
 * (tests/Support/booking_worker.php) memesan kamar terakhir bersamaan. Kunci baris hanya teruji antar-koneksi, jadi
 * datanya di-commit, tidak dibungkus transaksi seperti tes lain, dan dihapus sebelum serta sesudah setiap tes.
 */

const CONCURRENCY_HOTEL_CODE = 'KONKUR';

const CONCURRENCY_PROMO_CODE = 'KONKUR50';

beforeEach(function (): void {
    $this->artisan('migrate', ['--force' => true]);
    removeConcurrencyData();

    $this->hotel = Hotel::factory()->create(['code' => CONCURRENCY_HOTEL_CODE, 'name' => 'Hotel Uji Konkurensi']);
    $this->room = roomFor($this->hotel, ['name' => 'Kamar Terakhir']);
    $this->checkIn = CarbonImmutable::today()->addDays(20);
    ratesFrom($this->room, $this->checkIn, [300_000, 300_000], allotment: 1);
    $this->members = collect(range(1, 3))->map(fn (int $number): Member => Member::factory()->create(['email' => "konkurensi-{$number}@uji.test"]));
});

afterEach(function (): void {
    removeConcurrencyData();
});

function removeConcurrencyData(): void
{
    $hotelIds = DB::table('hotels')->where('code', CONCURRENCY_HOTEL_CODE)->pluck('id');
    $bookingIds = DB::table('bookings')->whereIn('hotel_id', $hotelIds)->pluck('id');
    $roomIds = DB::table('rooms')->whereIn('hotel_id', $hotelIds)->pluck('id');

    DB::table('payments')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('booking_discounts')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('promo_codes')->where('code', CONCURRENCY_PROMO_CODE)->delete();
    DB::table('booking_nights')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('booking_rooms')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('bookings')->whereIn('id', $bookingIds)->delete();
    DB::table('room_rates')->whereIn('room_id', $roomIds)->delete();
    DB::table('rooms')->whereIn('id', $roomIds)->delete();
    DB::table('room_types')->whereIn('hotel_id', $hotelIds)->delete();
    DB::table('hotel_domains')->whereIn('hotel_id', $hotelIds)->delete();
    DB::table('hotels')->whereIn('id', $hotelIds)->delete();
    DB::table('members')->where('email', 'like', 'konkurensi-%@uji.test')->delete();
}

/**
 * Menjalankan pekerja bersamaan: semua menyiapkan Laravel dan isian booking dulu, lalu dimulai serentak.
 *
 * @param  list<list<string>>  $jobs
 * @return list<array<string, mixed>>
 */
function runBookingWorkers(array $jobs): array
{
    $startFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'booking-start-'.bin2hex(random_bytes(6));
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'DB_DATABASE' => (string) config('database.connections.mariadb.database'),
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
        'PAYMENT_GATEWAY' => 'fake',
    ]);

    $workers = [];
    foreach ($jobs as $job) {
        $process = proc_open([PHP_BINARY, base_path('tests/Support/booking_worker.php'), ...$job, $startFile],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        expect($process)->toBeResource();
        $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2], 'early' => ''];
    }

    // Pekerja yang gagal saat persiapan langsung menulis hasil atau galatnya, bukan "ready".
    foreach ($workers as $index => $worker) {
        $line = fgets($worker['stdout']);
        if ($line !== "ready\n") {
            $workers[$index]['early'] = (string) $line;
        }
    }

    touch($startFile);

    $results = [];
    foreach ($workers as $worker) {
        $output = trim($worker['early'].stream_get_contents($worker['stdout']));
        $errors = (string) stream_get_contents($worker['stderr']);
        $exitCode = proc_close($worker['process']);

        expect($exitCode)->toBe(0, "Pekerja gagal (exit {$exitCode}): {$output} {$errors}");
        $results[] = json_decode($output, true) ?? ['result' => 'invalid', 'output' => $output, 'errors' => $errors];
    }

    unlink($startFile);

    return $results;
}

it('menjual kamar terakhir tepat satu kali kepada booking yang datang bersamaan', function (): void {
    $jobs = $this->members
        ->map(fn (Member $member): array => [(string) $member->id, (string) $this->room->id, $this->checkIn->toDateString(), '2', '600000', '-'])
        ->values()
        ->all();

    $results = runBookingWorkers($jobs);
    $booked = array_values(array_filter($results, fn (array $result): bool => $result['result'] === 'booked'));

    expect($booked)->toHaveCount(1, 'Hasil pekerja: '.json_encode($results));
    foreach ($results as $result) {
        if ($result['result'] !== 'booked') {
            expect($result)->toBe(['result' => 'unavailable', 'reason' => 'sold_out']);
        }
    }

    $booking = Booking::query()->where('hotel_id', $this->hotel->id)->sole();
    expect($booking->code)->toBe($booked[0]['code'])
        ->and($booking->status)->toBe(BookingStatus::Pending);
});

it('memakai kuota terakhir kode promo tepat satu kali, walau kamarnya berbeda', function (): void {
    // Setiap pekerja memesan kamarnya sendiri, jadi yang diperebutkan hanya kuota kode promo dan kunci barisnya.
    $promo = promoCode(['code' => CONCURRENCY_PROMO_CODE, 'quota' => 1]);
    $jobs = $this->members->values()->map(function (Member $member, int $index): array {
        $room = roomFor($this->hotel, ['name' => 'Kamar Promo '.($index + 1)]);
        ratesFrom($room, $this->checkIn, [300_000, 300_000], allotment: 1);

        return [(string) $member->id, (string) $room->id, $this->checkIn->toDateString(), '2', '550000', CONCURRENCY_PROMO_CODE];
    })->all();

    $results = runBookingWorkers($jobs);
    $booked = array_values(array_filter($results, fn (array $result): bool => $result['result'] === 'booked'));

    expect($booked)->toHaveCount(1, 'Hasil pekerja: '.json_encode($results));
    foreach ($results as $result) {
        if ($result['result'] !== 'booked') {
            expect($result)->toBe(['result' => 'unavailable', 'reason' => 'promo:quota_reached']);
        }
    }

    expect(DB::table('booking_discounts')->where('promo_code_id', $promo->id)->count())->toBe(1);
});
