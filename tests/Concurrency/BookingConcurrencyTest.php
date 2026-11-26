<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingEvent;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\SettleBooking;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\RoomRate;
use App\Domain\Inventory\RoomRateSheet;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
 * Uji konkurensi dengan proses PHP sungguhan (RANCANGAN-SKEMA.md §3.5; syarat selesai Fase 5). Beberapa pekerja
 * (tests/Support/booking_worker.php) memesan kamar terakhir bersamaan, dan pekerja tarif (tests/Support/rate_worker.php)
 * mengubah harga dan jatah pada saat yang sama. Kunci baris hanya teruji antar-koneksi, jadi datanya di-commit, tidak
 * dibungkus transaksi seperti tes lain, dan dihapus sebelum serta sesudah setiap tes.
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

    DB::table('payment_logs')->whereIn('payment_id', DB::table('payments')->whereIn('booking_id', $bookingIds)->pluck('id'))->delete();
    DB::table('payments')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('activity_log')->where('subject_type', Booking::class)->whereIn('subject_id', $bookingIds)->delete();
    DB::table('booking_discounts')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('promo_codes')->where('code', CONCURRENCY_PROMO_CODE)->delete();
    DB::table('booking_nights')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('booking_rooms')->whereIn('booking_id', $bookingIds)->delete();
    DB::table('bookings')->whereIn('id', $bookingIds)->delete();
    DB::table('room_rates')->whereIn('room_id', $roomIds)->delete();
    DB::table('activity_log')->where('subject_type', Room::class)->whereIn('subject_id', $roomIds)->delete();
    DB::table('activity_log')->where('subject_type', Hotel::class)->whereIn('subject_id', $hotelIds)->delete();
    DB::table('extrabed_rates')->whereIn('hotel_id', $hotelIds)->delete();
    DB::table('rooms')->whereIn('id', $roomIds)->delete();
    DB::table('room_types')->whereIn('hotel_id', $hotelIds)->delete();
    DB::table('hotel_domains')->whereIn('hotel_id', $hotelIds)->delete();
    DB::table('hotels')->whereIn('id', $hotelIds)->delete();
    DB::table('members')->where('email', 'like', 'konkurensi-%@uji.test')->delete();
    DB::table('staff')->where('email', 'like', 'konkurensi-%@uji.test')->delete();
}

/**
 * Menjalankan pekerja booking bersamaan.
 *
 * @param  list<list<string>>  $jobs  argumen setiap pekerja
 * @return list<array<string, mixed>>
 */
function runBookingWorkers(array $jobs): array
{
    return runWorkers(array_map(fn (array $job): array => ['booking_worker.php', ...$job], $jobs));
}

/**
 * Menjalankan pekerja bersamaan: semua menyiapkan Laravel dan isiannya dulu, lalu dimulai serentak.
 *
 * @param  list<list<string>>  $jobs  nama berkas pekerja di tests/Support, lalu argumennya
 * @param  (Closure(): void)|null  $whileRunning  dijalankan proses tes setelah pekerja dimulai, sebelum hasilnya dibaca
 * @return list<array<string, mixed>>
 */
function runWorkers(array $jobs, ?Closure $whileRunning = null): array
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
    foreach ($jobs as $arguments) {
        $worker = array_shift($arguments);
        $process = proc_open([PHP_BINARY, base_path('tests/Support/'.$worker), ...$arguments, $startFile],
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
    if ($whileRunning !== null) {
        $whileRunning();
    }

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

/**
 * Menunggu sampai koneksi lain sedang menjalankan SELECT ... FOR UPDATE, yaitu menunggu kunci yang dipegang proses tes.
 * Tanpa hak PROCESS, pengguna database tetap melihat koneksinya sendiri di PROCESSLIST, termasuk koneksi pekerja.
 */
function waitForLockingRead(): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::selectOne("select count(*) as total from information_schema.PROCESSLIST where ID <> CONNECTION_ID() and INFO like '%for update%'");
        if ($waiting->total > 0) {
            return;
        }
        usleep(20_000);
    }

    throw new RuntimeException('Pekerja tidak sampai menunggu kunci baris tarif.');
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

it('menerima perubahan tarif bersamaan pada malam yang belum punya tarif, satu per satu', function (): void {
    // Malam kosong: kunci FOR UPDATE pada baris yang belum ada mengunci celah indeks, dan dua penyisipan yang saling
    // menunggu celah itu berakhir deadlock. Transaksinya diulang, jadi semua staf berhasil.
    $from = $this->checkIn->addDays(10);
    $to = $from->addDays(6);
    $jobs = collect(range(1, 3))->map(function (int $number) use ($from, $to): array {
        $staff = Staff::factory()->create(['email' => "konkurensi-staf-{$number}@uji.test"]);

        return ['rate_worker.php', 'room:'.$this->room->id, (string) $staff->id, $from->toDateString(), $to->toDateString(), (string) (400_000 + $number * 10_000), '2'];
    })->all();

    $results = runWorkers($jobs);

    expect($results)->toBe(array_fill(0, 3, ['result' => 'updated', 'changed' => 7, 'unchanged' => 0, 'below_sold' => 0]), 'Hasil pekerja: '.json_encode($results));
    $rates = RoomRate::query()->where('room_id', $this->room->id)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get();
    // Setiap perubahan utuh: semua malam memakai harga staf yang terakhir.
    expect($rates)->toHaveCount(7)
        ->and($rates->pluck('price')->unique()->values()->all())->toHaveCount(1)
        ->and(Activity::query()->inLog(RoomRateSheet::LOG)->where('subject_id', $this->room->id)->count())->toBe(3);
    // Hanya staf pertama yang membuat malam itu; yang lain mencatat harga sebelumnya.
    $created = Activity::query()->inLog(RoomRateSheet::LOG)->where('subject_id', $this->room->id)->get()
        ->filter(fn (Activity $entry): bool => collect($entry->getProperty('changes'))->every(fn (array $change): bool => $change['from'] === null));
    expect($created)->toHaveCount(1);
});

it('menghitung kamar terjual dengan benar saat jatah ditutup bersamaan dengan booking kamar terakhir', function (): void {
    $staff = Staff::factory()->create(['email' => 'konkurensi-staf@uji.test']);
    $checkOut = $this->checkIn->addDay();
    $jobs = [
        ...$this->members->take(2)->map(fn (Member $member): array => [
            'booking_worker.php', (string) $member->id, (string) $this->room->id, $this->checkIn->toDateString(), '2', '600000', '-',
        ])->values()->all(),
        ['rate_worker.php', 'room:'.$this->room->id, (string) $staff->id, $this->checkIn->toDateString(), $checkOut->toDateString(), '-', '0'],
    ];

    $results = runWorkers($jobs);
    $booked = array_values(array_filter($results, fn (array $result): bool => $result['result'] === 'booked'));
    $update = $results[2];

    // Booking yang masuk lebih dulu tetap berlaku dan staf diberi tahu; sesudah jatah ditutup, booking ditolak. Dalam
    // praktik pekerja tarif hampir selalu lebih dulu; urutan sebaliknya diuji pasti di tes berikutnya.
    expect($booked)->toHaveCount($update['below_sold'] === 2 ? 1 : 0, 'Hasil pekerja: '.json_encode($results))
        ->and($update)->toMatchArray(['result' => 'updated', 'changed' => 2]);
    foreach (array_slice($results, 0, 2) as $result) {
        if ($result['result'] !== 'booked') {
            expect($result)->toBe(['result' => 'unavailable', 'reason' => 'sold_out']);
        }
    }
    expect(Booking::query()->where('hotel_id', $this->hotel->id)->count())->toBe(count($booked));
});

it('menghitung booking yang selesai selama perubahan jatah menunggu kunci baris tarif', function (): void {
    // Proses tes berperan sebagai booking yang sedang berjalan: memegang kunci baris tarif, lalu menyelesaikan booking
    // kamar terakhir setelah pekerja tarif mulai menunggu kunci itu. Kamar terjual harus dihitung sesudah kunci
    // didapat; bila dihitung lebih dulu, potret data REPEATABLE READ tidak memuat booking ini dan staf tidak diberi tahu.
    $staff = Staff::factory()->create(['email' => 'konkurensi-staf@uji.test']);
    $nights = [$this->checkIn->toDateString(), $this->checkIn->addDay()->toDateString()];

    DB::beginTransaction();
    try {
        RoomRate::query()->where('room_id', $this->room->id)->whereIn('date', $nights)->orderBy('date')->lockForUpdate()->get();
        $job = ['rate_worker.php', 'room:'.$this->room->id, (string) $staff->id, $nights[0], $nights[1], '-', '0'];
        $results = runWorkers([$job], function () use ($nights): void {
            waitForLockingRead();
            bookNights($this->room, $nights, 1, BookingStatus::Paid, member: $this->members->first());
            DB::commit();
        });
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    expect($results)->toBe([['result' => 'updated', 'changed' => 2, 'unchanged' => 0, 'below_sold' => 2]]);
});

it('menghitung extrabed yang terjual selama perubahan jatah extrabed menunggu kunci', function (): void {
    // Sama dengan tes sebelumnya, untuk lembar tarif extrabed hotel: booking dengan dua extrabed selesai selama pekerja
    // tarif menunggu kunci baris extrabed_rates, jadi jatah 1 berada di bawah yang sudah terjual pada kedua malam.
    $staff = Staff::factory()->create(['email' => 'konkurensi-staf@uji.test']);
    $nights = [$this->checkIn->toDateString(), $this->checkIn->addDay()->toDateString()];
    foreach ($nights as $night) {
        ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $night, 'price' => 150_000, 'allotment' => 2]);
    }

    DB::beginTransaction();
    try {
        ExtrabedRate::query()->where('hotel_id', $this->hotel->id)->whereIn('date', $nights)->orderBy('date')->lockForUpdate()->get();
        $job = ['rate_worker.php', 'extrabed:'.$this->hotel->id, (string) $staff->id, $nights[0], $nights[1], '-', '1'];
        $results = runWorkers([$job], function () use ($nights): void {
            waitForLockingRead();
            bookNights($this->room, $nights, 1, BookingStatus::Paid, extrabeds: 2, member: $this->members->first());
            DB::commit();
        });
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    expect($results)->toBe([['result' => 'updated', 'changed' => 2, 'unchanged' => 0, 'below_sold' => 2]]);
});

/**
 * Status booking dan jejak statusnya, untuk memeriksa bahwa pelunasan dan kedaluwarsa tidak bercampur.
 *
 * @return array{booking: BookingStatus, payment: PaymentStatus, paid_amount: int|null, events: list<string>}
 */
function settlementState(Payment $payment): array
{
    $payment->refresh();

    return [
        'booking' => Booking::query()->findOrFail($payment->booking_id)->status,
        'payment' => $payment->status,
        'paid_amount' => $payment->paid_amount,
        'events' => Activity::query()->where('subject_type', Booking::class)->where('subject_id', $payment->booking_id)
            ->oldest('id')->pluck('event')->all(),
    ];
}

it('melunasi booking tepat satu kali walau dua cek status Doku berjalan bersamaan', function (): void {
    $payment = pendingDokuPayment($this->room, 300_000, member: $this->members[0]);

    $results = runWorkers([['doku_worker.php', 'check', (string) $payment->id], ['doku_worker.php', 'check', (string) $payment->id]]);

    expect(collect($results)->pluck('result')->sort()->values()->all())->toBe(['paid', 'unchanged'], 'Hasil pekerja: '.json_encode($results))
        ->and(settlementState($payment))->toBe([
            'booking' => BookingStatus::Paid,
            'payment' => PaymentStatus::Paid,
            'paid_amount' => 300_000,
            'events' => [BookingEvent::Paid->value],
        ])
        ->and(PaymentLog::query()->where('payment_id', $payment->id)->count())->toBe(2);
});

it('tidak mencampur pelunasan dan kedaluwarsa yang berjalan bersamaan pada booking yang sama', function (): void {
    $payment = pendingDokuPayment($this->room, 300_000, expiresAt: CarbonImmutable::now()->subMinute(), member: $this->members[0]);

    $results = runWorkers([['doku_worker.php', 'check', (string) $payment->id], ['doku_worker.php', 'expire', (string) $payment->id]]);
    $state = settlementState($payment);

    // Yang lebih dulu mengunci tagihan menang; pembayaran yang kalah tetap tercatat untuk staf.
    $paidFirst = ['booking' => BookingStatus::Paid, 'payment' => PaymentStatus::Paid, 'paid_amount' => 300_000, 'events' => [BookingEvent::Paid->value]];
    $expiredFirst = ['booking' => BookingStatus::Expired, 'payment' => PaymentStatus::Expired, 'paid_amount' => 300_000,
        'events' => [BookingEvent::Expired->value, BookingEvent::PaymentUnsettled->value]];

    expect($state === $paidFirst || $state === $expiredFirst)->toBeTrue('Keadaan akhir: '.json_encode($state).' Hasil pekerja: '.json_encode($results))
        ->and($results[0]['result'])->toBe($state === $paidFirst ? 'paid' : 'unchanged')
        ->and($results[1]['count'])->toBe($state === $paidFirst ? 0 : 1);
});

it('mencatat pembayaran yang datang setelah kedaluwarsa tepat satu kali walau dua cek status berjalan bersamaan', function (): void {
    $payment = pendingDokuPayment($this->room, 300_000, expiresAt: CarbonImmutable::now()->subMinute(), member: $this->members[0]);
    app(SettleBooking::class)->expireOverdue();

    $results = runWorkers([['doku_worker.php', 'check', (string) $payment->id], ['doku_worker.php', 'check', (string) $payment->id]]);

    expect(collect($results)->pluck('result')->all())->toBe(['unchanged', 'unchanged'], 'Hasil pekerja: '.json_encode($results))
        ->and(settlementState($payment))->toBe([
            'booking' => BookingStatus::Expired,
            'payment' => PaymentStatus::Expired,
            'paid_amount' => 300_000,
            'events' => [BookingEvent::Expired->value, BookingEvent::PaymentUnsettled->value],
        ]);
});
