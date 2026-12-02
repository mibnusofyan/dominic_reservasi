<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Booking\Quoter;
use App\Domain\Catalog\Room;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Isian dan bantuan tes pemesanan API mobile (docs/mobile/KONTRAK-API.md §5), di atas katalog MobileCatalog dengan waktu
 * dibekukan 30 November 2026 09.00 WIB: kamar 11 (Deluxe Double, boleh extrabed, jatah 3) untuk 4–6 Desember 2026, dua
 * malam seharga Rp450.000 dan Rp480.000, extrabed Rp150.000 dan Rp175.000.
 */
final class MobileBooking
{
    public const string API = 'http://localhost/api/mobile/v1/';

    /** Idempotency-Key contoh (UUID v4). */
    public const string KEY = '0b9f3c1e-6a2d-4e8f-9c7b-1d2e3f4a5b6c';

    /** Halaman bayar di jawaban Doku tiruan. */
    public const string DOKU_PAGE = 'https://sandbox.doku.com/checkout-link-v2/token-halaman-1';

    /**
     * Isian POST /bookings/quote.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function quoteBody(array $overrides = []): array
    {
        return [
            'room_id' => 11,
            'check_in' => '2026-12-04',
            'check_out' => '2026-12-06',
            'rooms' => 1,
            'guests' => 2,
            'extrabeds' => 0,
            ...$overrides,
        ];
    }

    /**
     * Isian POST /bookings. Tanpa expected_amount, tagihannya sesuai rincian saat ini untuk member itu.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Member $member, array $overrides = []): array
    {
        $body = [
            ...self::quoteBody(),
            'guest_name' => 'Rina Wulandari',
            'phone' => '0812-3456-7890',
            'pickup_point' => null,
            'special_request' => null,
            ...$overrides,
        ];
        $body['expected_amount'] ??= self::amountDue($member, $body);

        return $body;
    }

    /**
     * Tagihan untuk isian itu menurut Quoter situs.
     *
     * @param  array<string, mixed>  $body
     */
    public static function amountDue(Member $member, array $body): int
    {
        $checkIn = CarbonImmutable::parse((string) $body['check_in']);
        $nights = (int) $checkIn->diffInDays(CarbonImmutable::parse((string) $body['check_out']));
        $stay = new Stay($checkIn, $nights, (int) $body['rooms'], (int) $body['guests']);

        return app(Quoter::class)
            ->quote(Room::query()->findOrFail($body['room_id']), $stay, (int) ($body['extrabeds'] ?? 0), $member, $body['promo_code'] ?? null)
            ->amountDue();
    }

    /**
     * Doku sandbox menjawab setiap permintaan halaman bayar dengan halaman yang sama. Pakai bersama useDokuSandbox().
     */
    public static function fakeDokuCheckout(): void
    {
        Http::fake(['api-sandbox.doku.com/checkout/v1/payment' => fn (Request $request) => Http::response(
            self::dokuCheckoutBody((string) $request['order']['invoice_number']),
        )]);
    }

    /**
     * Jawaban Doku yang berhasil membuat halaman bayar DOKU_PAGE.
     *
     * @return array<string, mixed>
     */
    public static function dokuCheckoutBody(string $invoice = 'DM-APAPUN'): array
    {
        return [
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['invoice_number' => $invoice, 'currency' => 'IDR'],
                'payment' => ['url' => self::DOKU_PAGE, 'payment_due_date' => 29],
            ],
        ];
    }
}
