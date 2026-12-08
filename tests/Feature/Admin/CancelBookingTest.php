<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingHistory;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\AvailabilityStatus;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Member\MemberDeletion;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Staff\Staff;
use App\Notifications\BookingCancelled;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    Notification::fake();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu', 'code' => 'DM', 'phone' => '0281 123456', 'email' => 'info@hotel.test',
    ]);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    // Satu kamar saja malam itu, jadi booking yang menunggu atau lunas menghabiskannya.
    ratesFrom($this->room, $this->checkIn, [300_000], allotment: 1);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);

    Permission::findOrCreate('bookings.manage', 'staff');
    Role::findOrCreate('staf-booking', 'staff')->syncPermissions(['bookings.manage']);
    $this->staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Resepsionis']);
    $this->staff->assignRole('staf-booking');
    $this->staff->hotels()->attach($this->hotel);
    $this->base = 'http://localhost/admin/bookings/';
});

/**
 * Booking satu malam dengan tagihannya, berstatus tertentu.
 */
function cancellable(object $test, BookingStatus $status, ?CarbonImmutable $night = null): Booking
{
    $booking = bookNights($test->room, [($night ?? $test->checkIn)->toDateString()], 1, $status, member: $test->member);
    $booking->forceFill(['code' => 'DM-BTL'.$booking->id, 'total' => 300_000, 'locale' => 'en', 'paid_at' => $status === BookingStatus::Paid ? now() : null])->save();
    $booking->payments()->create([
        'gateway' => GatewayCode::Doku, 'invoice_number' => $booking->code, 'amount' => 300_000,
        'status' => $status === BookingStatus::Paid ? PaymentStatus::Paid : PaymentStatus::Pending,
    ]);

    return $booking;
}

function stayStatus(object $test): AvailabilityStatus
{
    $result = app(AvailabilitySearch::class)->forRooms(collect([$test->room]), new Stay($test->checkIn, 1, 1, 2))->first();

    return $result->status;
}

it('membatalkan booking yang menunggu pembayaran, menutup tagihannya, dan memberi tahu tamu', function (): void {
    $booking = cancellable($this, BookingStatus::Pending);
    expect(stayStatus($this))->toBe(AvailabilityStatus::SoldOut);

    $this->actingAs($this->staff, 'staff')
        ->post($this->base.$booking->code.'/cancel', ['status' => 'pending', 'reason' => 'Tamu meminta batal lewat telepon.', 'notify_guest' => '1'])
        ->assertRedirect(route('admin.bookings.show', ['code' => $booking->code]))
        ->assertSessionHas('status', 'Booking dibatalkan. Email pemberitahuan dikirim ke tamu.');

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->cancelled_by)->toBe($this->staff->id)
        ->and($booking->cancelled_at)->not->toBeNull()
        ->and($booking->payments()->sole()->status)->toBe(PaymentStatus::Expired)
        // Kamar kembali tersedia tanpa ada stok yang disentuh.
        ->and(stayStatus($this))->toBe(AvailabilityStatus::Available);

    $entry = app(BookingHistory::class)->of($booking)->sole();
    expect($entry->event)->toBe('cancelled')
        ->and($entry->causer?->is($this->staff))->toBeTrue()
        ->and($entry->properties?->toArray())->toBe(['reason' => 'Tamu meminta batal lewat telepon.', 'from' => 'pending', 'guest_notified' => true, 'hotel_id' => $booking->hotel_id]);

    Notification::assertSentTo($this->member, BookingCancelled::class, fn (BookingCancelled $notification): bool => $notification->locale === 'en'
        && $notification->bookingUrl === 'http://satu.dominicgroups.test/bookings/'.$booking->code);

    // Pembayaran yang datang belakangan tidak melunasi booking yang sudah dibatalkan.
    expect(app(SettleBooking::class)->paid(Payment::query()->sole(), 300_000))->toBeFalse()
        ->and($booking->refresh()->status)->toBe(BookingStatus::Cancelled);
});

it('membatalkan booking lunas tanpa email bila staf tidak mencentangnya, dan tagihannya tetap lunas', function (): void {
    $booking = cancellable($this, BookingStatus::Paid);

    $this->actingAs($this->staff, 'staff')
        ->post($this->base.$booking->code.'/cancel', ['status' => 'paid', 'reason' => 'Pesanan ganda.'])
        ->assertSessionHas('status', 'Booking dibatalkan tanpa email ke tamu.');

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->payments()->sole()->status)->toBe(PaymentStatus::Paid)
        ->and(app(BookingHistory::class)->of($booking)->sole()->getProperty('guest_notified'))->toBeFalse();
    Notification::assertNothingSent();
});

it('menyebut pengembalian dana dan kontak hotel di email pembatalan booking lunas', function (): void {
    $paid = cancellable($this, BookingStatus::Paid);
    $pending = cancellable($this, BookingStatus::Pending, $this->checkIn->addDays(3));

    $mail = (new BookingCancelled($paid->load(['hotel', 'rooms']), 'http://satu.dominicgroups.test/bookings/'.$paid->code))->toMail(new AnonymousNotifiable);
    expect($mail->subject)->toBe('Booking '.$paid->code.' dibatalkan oleh hotel')
        ->and($mail->actionText)->toBe('Lihat booking')
        ->and((string) $mail->render())->toContain('Booking Anda di Hotel Satu dibatalkan oleh hotel.')
        ->toContain('Kamar: Deluxe Twin × 1')
        ->toContain('Pengembalian dana untuk pembayaran yang sudah Anda lakukan diurus langsung oleh hotel.')
        ->toContain('Bila ada pertanyaan, hubungi hotel: 0281 123456, info@hotel.test.');

    $unpaid = (string) (new BookingCancelled($pending->load(['hotel', 'rooms']), 'http://satu.dominicgroups.test/bookings/'.$pending->code))->toMail(new AnonymousNotifiable)->render();
    expect($unpaid)->not->toContain('Pengembalian dana');
});

it('tidak membatalkan booking yang statusnya berubah sejak halamannya dibuka', function (): void {
    $booking = cancellable($this, BookingStatus::Pending);
    // Tamu baru saja membayar saat staf mengisi alasan.
    $booking->update(['status' => BookingStatus::Paid]);

    $this->actingAs($this->staff, 'staff')
        ->post($this->base.$booking->code.'/cancel', ['status' => 'pending', 'reason' => 'Tamu meminta batal.', 'notify_guest' => '1'])
        ->assertRedirect(route('admin.bookings.show', ['code' => $booking->code]))
        ->assertSessionHas('error', 'Status booking ini berubah sejak halamannya dibuka. Periksa lagi sebelum membatalkan.');

    expect($booking->refresh()->status)->toBe(BookingStatus::Paid)
        ->and(app(BookingHistory::class)->of($booking))->toBeEmpty();
    Notification::assertNothingSent();
});

it('meminta alasan dan hanya menerima booking yang menunggu atau lunas', function (): void {
    $booking = cancellable($this, BookingStatus::Pending);
    $expired = cancellable($this, BookingStatus::Expired, $this->checkIn->addDays(3));
    $url = $this->base.$booking->code.'/cancel';

    $this->actingAs($this->staff, 'staff')->post($url, ['status' => 'pending', 'reason' => ''])
        ->assertSessionHasErrors(['reason' => 'Alasan pembatalan wajib diisi.']);
    $this->actingAs($this->staff, 'staff')->post($url, ['status' => 'expired', 'reason' => 'Coba.'])
        ->assertSessionHasErrors('status');
    $this->actingAs($this->staff, 'staff')->post($url, ['status' => 'pending', 'reason' => str_repeat('a', 501)])
        ->assertSessionHasErrors('reason');
    expect($booking->refresh()->status)->toBe(BookingStatus::Pending);

    // Booking yang sudah kedaluwarsa tidak punya formulir pembatalan, dan kiriman yang dipaksa ditolak.
    $this->actingAs($this->staff, 'staff')->get($this->base.$expired->code)->assertOk()->assertDontSee('Batalkan booking');
    $this->actingAs($this->staff, 'staff')->post($this->base.$expired->code.'/cancel', ['status' => 'pending', 'reason' => 'Coba.'])
        ->assertSessionHas('error');
    expect($expired->refresh()->status)->toBe(BookingStatus::Expired);
});

it('hanya membatalkan booking hotel aktif oleh staf yang punya hak booking', function (): void {
    $foreign = bookNights(roomFor($this->other), [$this->checkIn->toDateString()], 1, BookingStatus::Pending);
    $own = cancellable($this, BookingStatus::Pending);

    $this->actingAs($this->staff, 'staff')->post($this->base.$foreign->code.'/cancel', ['status' => 'pending', 'reason' => 'Coba.'])->assertNotFound();

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->post($this->base.$own->code.'/cancel', ['status' => 'pending', 'reason' => 'Coba.'])->assertForbidden();

    expect($foreign->refresh()->status)->toBe(BookingStatus::Pending)
        ->and($own->refresh()->status)->toBe(BookingStatus::Pending);
});

it('menampilkan formulir pembatalan lalu riwayat status setelah dibatalkan', function (): void {
    $booking = cancellable($this, BookingStatus::Pending);

    $this->actingAs($this->staff, 'staff')->get($this->base.$booking->code)
        ->assertSeeInOrder(['Riwayat status', 'Belum ada catatan.', 'Batalkan booking', 'Alasan pembatalan', 'Kirim email pemberitahuan ke tamu (tamu@example.test)'])
        ->assertSee('name="notify_guest" value="1"', false)
        ->assertSee('checked', false);

    $this->actingAs($this->staff, 'staff')->post($this->base.$booking->code.'/cancel', ['status' => 'pending', 'reason' => 'Tamu meminta batal.', 'notify_guest' => '1']);

    $this->actingAs($this->staff, 'staff')->get($this->base.$booking->code)
        ->assertSee('Booking dibatalkan. Email pemberitahuan dikirim ke tamu.')
        ->assertSeeInOrder(['Dibatalkan', 'Riwayat status', 'Staf: Rina Resepsionis', 'Dibatalkan staf hotel', 'Alasan: Tamu meminta batal.',
            'Sebelumnya Menunggu bayar', 'Email pemberitahuan dikirim ke tamu'])
        ->assertDontSee('Alasan pembatalan');
});

it('tidak menawarkan email pemberitahuan bila akun member tamu sudah dihapus', function (): void {
    // Booking lunas yang masa menginapnya sudah lewat tidak menahan penghapusan akun, tapi masih bisa dibatalkan staf.
    $booking = cancellable($this, BookingStatus::Paid, CarbonImmutable::today()->subDays(5));
    expect(app(MemberDeletion::class)->delete($this->member))->toBe([]);

    $this->actingAs($this->staff, 'staff')->get($this->base.$booking->code)
        ->assertOk()
        ->assertSeeInOrder(['Batalkan booking', 'Alasan pembatalan', 'Email pemberitahuan tidak dikirim karena akun member tamu ini sudah dihapus.'])
        ->assertDontSee('name="notify_guest"', false)
        ->assertDontSee('Kirim email pemberitahuan ke tamu');

    $this->actingAs($this->staff, 'staff')
        ->post($this->base.$booking->code.'/cancel', ['status' => 'paid', 'reason' => 'Pesanan ganda.'])
        ->assertSessionHas('status', 'Booking dibatalkan tanpa email ke tamu.');

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and(app(BookingHistory::class)->of($booking)->sole()->getProperty('guest_notified'))->toBeFalse();
    Notification::assertSentTimes(BookingCancelled::class, 0);
});
