<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use App\Domain\Member\Member;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Promotion\BookingDiscountType;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membuat satu kamar beserta hotelnya, untuk tes di berkas ini.
 */
function makeRoom(): Room
{
    $hotel = Hotel::factory()->create();
    $type = RoomType::query()->create(['hotel_id' => $hotel->id, 'name' => 'Deluxe']);

    return Room::query()->create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $type->id,
        'name' => 'Deluxe Double',
        'capacity' => 2,
        'bed_type' => BedType::Double,
        'base_price' => 400_000,
        'total_units' => 5,
    ]);
}

function makeBooking(Room $room, string $code = 'DM-TEST01'): Booking
{
    return Booking::query()->create([
        'code' => $code,
        'hotel_id' => $room->hotel_id,
        'member_id' => Member::factory()->create()->id,
        'source' => BookingSource::Web,
        'status' => BookingStatus::Pending,
        'check_in_date' => '2027-01-10',
        'check_out_date' => '2027-01-12',
        'guest_count' => 2,
        'guest_name' => 'Tamu Uji',
        'room_subtotal' => 800_000,
        'total' => 800_000,
    ]);
}

it('membuat semua tabel domain dari rancangan skema', function (): void {
    $tables = [
        'hotels', 'hotel_domains', 'hotel_contents', 'sliders', 'countries',
        'staff', 'hotel_staff', 'members', 'member_social_accounts',
        'room_types', 'rooms', 'facilities', 'gallery_categories', 'gallery_items', 'packages', 'promos', 'events',
        'room_rates', 'extrabed_rates',
        'bookings', 'booking_rooms', 'booking_nights',
        'payments', 'payment_logs', 'payment_accounts',
        'promo_codes', 'loyalty_tiers', 'booking_discounts', 'reviews',
    ];

    expect($tables)->toHaveCount(29);

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Tabel {$table} tidak ada.");
    }
});

it('tidak memakai trigger maupun stored procedure', function (): void {
    $database = DB::connection()->getDatabaseName();

    expect(DB::table('information_schema.triggers')->where('trigger_schema', $database)->count())->toBe(0)
        ->and(DB::table('information_schema.routines')->where('routine_schema', $database)->count())->toBe(0);
});

it('menolak dua baris harga untuk kamar dan malam yang sama', function (): void {
    $room = makeRoom();
    $rate = ['room_id' => $room->id, 'date' => '2027-01-10', 'price' => 400_000, 'allotment' => 5];

    RoomRate::query()->create($rate);

    expect(fn () => RoomRate::query()->create($rate))->toThrow(UniqueConstraintViolationException::class);
});

it('menolak kode booking ganda', function (): void {
    $room = makeRoom();
    makeBooking($room);

    expect(fn () => makeBooking($room))->toThrow(UniqueConstraintViolationException::class);
});

it('menyimpan satu booking lengkap dengan kamar, malam, tagihan, dan potongan', function (): void {
    $room = makeRoom();
    $booking = makeBooking($room);

    $bookingRoom = $booking->rooms()->create([
        'room_id' => $room->id, 'room_name' => $room->name, 'bed_type' => $room->bed_type, 'quantity' => 1, 'subtotal' => 800_000,
    ]);

    foreach (['2027-01-10', '2027-01-11'] as $date) {
        $bookingRoom->nights()->create([
            'booking_id' => $booking->id, 'room_id' => $room->id, 'date' => $date, 'quantity' => 1, 'unit_price' => 400_000,
        ]);
    }

    $booking->payments()->create([
        'gateway' => GatewayCode::Doku, 'invoice_number' => $booking->code, 'amount' => 800_000, 'status' => PaymentStatus::Pending,
    ]);
    $booking->discounts()->create(['type' => BookingDiscountType::Loyalty, 'label' => 'Tamu berulang 5%', 'amount' => 40_000]);

    $booking = Booking::query()->with(['rooms.nights', 'payments', 'discounts', 'hotel', 'member'])->findOrFail($booking->id);

    expect($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->status->holdsInventory())->toBeTrue()
        ->and($booking->check_in_date->toDateString())->toBe('2027-01-10')
        ->and($booking->rooms)->toHaveCount(1)
        ->and($booking->rooms->first()->nights)->toHaveCount(2)
        ->and($booking->payments->first()->status)->toBe(PaymentStatus::Pending)
        ->and($booking->discounts->first()->type)->toBe(BookingDiscountType::Loyalty);
});

it('menolak dua potongan bertipe sama pada satu booking', function (): void {
    $booking = makeBooking(makeRoom());
    $discount = ['type' => BookingDiscountType::Loyalty, 'label' => 'Tamu berulang', 'amount' => 10_000];

    $booking->discounts()->create($discount);

    expect(fn () => $booking->discounts()->create($discount))->toThrow(UniqueConstraintViolationException::class);
});

it('membolehkan beberapa tagihan tanpa nomor invoice tetapi menolak nomor invoice ganda', function (): void {
    $booking = makeBooking(makeRoom());
    $payment = ['gateway' => GatewayCode::Doku, 'amount' => 800_000, 'status' => PaymentStatus::Expired];

    // Booking lama tanpa nomor transaksi.
    $booking->payments()->create($payment);
    $booking->payments()->create($payment);
    expect(Payment::query()->whereNull('invoice_number')->count())->toBe(2);

    $booking->payments()->create($payment + ['invoice_number' => 'DM-00001']);

    expect(fn () => $booking->payments()->create($payment + ['invoice_number' => 'DM-00001']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('menolak penghapusan kamar yang punya riwayat booking', function (): void {
    $room = makeRoom();
    $booking = makeBooking($room);
    $booking->rooms()->create([
        'room_id' => $room->id, 'room_name' => $room->name, 'bed_type' => $room->bed_type, 'quantity' => 1, 'subtotal' => 800_000,
    ]);

    // Hapus lunas lewat aplikasi tetap bisa, dan riwayat booking tetap menunjuk kamarnya.
    $room->delete();
    expect($booking->rooms()->first()->room?->name)->toBe('Deluxe Double');

    // Hapus permanen ditolak database.
    expect(fn () => $room->forceDelete())->toThrow(QueryException::class);
});

it('menyimpan kredensial pembayaran dalam bentuk terenkripsi', function (): void {
    $account = PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'client_id' => 'CLIENT-UJI', 'secret_key' => 'RAHASIA-UJI', 'due_minutes' => 60,
    ]);

    $stored = DB::table('payment_accounts')->where('id', $account->id)->first();

    expect($stored->secret_key)->not->toContain('RAHASIA-UJI')
        ->and($stored->client_id)->not->toContain('CLIENT-UJI')
        ->and($account->refresh()->secret_key)->toBe('RAHASIA-UJI')
        ->and($account->toArray())->not->toHaveKeys(['client_id', 'secret_key']);
});

it('membolehkan member tanpa email lebih dari satu tetapi menolak email ganda', function (): void {
    Member::factory()->create(['email' => null]);
    Member::factory()->create(['email' => null]);
    Member::factory()->create(['email' => 'Tamu@Example.com ']);

    expect(Member::query()->where('email', 'tamu@example.com')->exists())->toBeTrue()
        ->and(fn () => Member::factory()->create(['email' => 'tamu@example.com']))
        ->toThrow(UniqueConstraintViolationException::class);
});
