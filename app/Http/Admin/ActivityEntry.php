<?php

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingHistory;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Inventory\ExtrabedRateSheet;
use App\Domain\Inventory\RoomRateSheet;
use App\Domain\Member\Member;
use App\Domain\Member\MemberHistory;
use App\Domain\Member\Review;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Promotion\PromoCode;
use App\Domain\Staff\Staff;
use App\Domain\Staff\StaffHistory;
use App\Http\Admin\Controllers\LoyaltyTierController;
use App\Http\Admin\Controllers\PositionController;
use App\Http\Admin\Controllers\PromoCodeController;
use App\Http\Admin\Controllers\RateController;
use App\Http\Admin\Controllers\ReviewController;
use App\Http\Admin\Controllers\RoomController;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * Satu catatan activity_log seperti yang dibaca staf (matriks fitur E-26): bagian, pelaku, hotel, nama data, dan
 * tautannya. Setiap log menyimpan datanya sedikit berbeda, jadi aturan per log dikumpulkan di sini. Subjek catatan perlu
 * dimuat bersama booking ulasannya dan kamar yang sudah dihapus (ActivityLogController).
 */
final class ActivityEntry
{
    /** Label setiap log, dalam urutan menu panel admin. */
    public const array AREAS = [
        BookingHistory::LOG => 'Booking',
        MemberHistory::LOG => 'Member',
        PromoCodeController::LOG => 'Kode promo',
        LoyaltyTierController::LOG => 'Diskon tamu berulang',
        ReviewController::LOG => 'Ulasan',
        RoomController::LOG => 'Kamar',
        RoomRateSheet::LOG => 'Harga & jatah kamar',
        ExtrabedRateSheet::LOG => 'Harga & jatah extrabed',
        HotelHistory::LOG => 'Hotel',
        PaymentSettingsHistory::LOG => 'Pembayaran',
        StaffHistory::LOG => 'Staf',
        PositionController::LOG => 'Posisi',
    ];

    public static function area(Activity $entry): string
    {
        $log = (string) $entry->log_name;

        return self::AREAS[$log] ?? $log;
    }

    /**
     * Pelaku: staf, tamu yang membuat booking, akun yang sudah dihapus, atau sistem, misalnya untuk pelunasan dari
     * penyedia pembayaran dan booking yang kedaluwarsa.
     */
    public static function actor(Activity $entry): string
    {
        $causer = $entry->causer;

        return match (true) {
            $causer instanceof Staff => 'Staf: '.$causer->fullName(),
            $causer instanceof Member => 'Tamu: '.$causer->displayName(),
            $entry->causer_type !== null => 'Akun yang sudah dihapus',
            default => 'Sistem',
        };
    }

    /**
     * Hotel catatan itu; kosong untuk data seluruh grup, seperti staf, posisi, diskon tamu berulang, serta kode promo dan
     * akun pembayaran untuk semua hotel.
     */
    public static function hotelId(Activity $entry): ?int
    {
        $id = $entry->getProperty('hotel_id');

        return is_int($id) ? $id : null;
    }

    /**
     * Nama data yang diubah. Catatan yang menyimpan namanya sendiri tetap terbaca setelah datanya dihapus; catatan lain
     * memakai data yang masih ada.
     */
    public static function name(Activity $entry): ?string
    {
        $label = $entry->getProperty('label');

        if (is_string($label) && $label !== '') {
            return $label;
        }

        $subject = $entry->subject;

        return match (true) {
            $subject instanceof Booking => $subject->code,
            $subject instanceof Room => $subject->name,
            $subject instanceof Hotel => $entry->log_name === ExtrabedRateSheet::LOG ? 'Extrabed' : $subject->name,
            $subject instanceof Member => $subject->displayName(),
            $subject instanceof Staff => $subject->fullName(),
            $subject instanceof PaymentAccount => $subject->hotel_id === null ? 'Akun Doku untuk semua hotel' : 'Akun Doku khusus hotel',
            default => null,
        };
    }

    /**
     * Tautan ke data itu, bila masih ada. Data milik satu hotel hanya bisa dibuka dari hotel aktifnya (TL-07), jadi data
     * hotel lain baru tertaut setelah berganti hotel aktif.
     */
    public static function url(Activity $entry, ?int $activeHotelId): ?string
    {
        $subject = $entry->subject;
        $here = static fn (?int $hotelId): bool => $hotelId !== null && $hotelId === $activeHotelId;

        return match (true) {
            $subject instanceof Booking => $here($subject->hotel_id) ? route('admin.bookings.show', ['code' => $subject->code]) : null,
            // Ulasan tampil di rincian bookingnya, bersama undangan ulasannya.
            $subject instanceof Review => $here($subject->hotel_id) ? route('admin.bookings.show', ['code' => $subject->booking->code]) : null,
            $subject instanceof Room => self::roomUrl($entry, $subject, $here($subject->hotel_id)),
            $subject instanceof Hotel && $entry->log_name === ExtrabedRateSheet::LOG => $here($subject->id)
                ? route('admin.rates.index', ['sheet' => RateController::EXTRABED] + self::month($entry))
                : null,
            $subject instanceof Hotel => route('admin.hotels.edit', ['hotel' => $subject->id]),
            $subject instanceof PromoCode => $subject->hotel_id === null || $here($subject->hotel_id)
                ? route('admin.promo-codes.edit', ['promoCode' => $subject->id])
                : null,
            $subject instanceof Member => route('admin.members.show', ['member' => $subject->id]),
            $subject instanceof Staff => route('admin.staff.edit', ['staff' => $subject->id]),
            $subject instanceof Role => route('admin.positions.edit', ['position' => $subject->id]),
            // Tingkat diskon dan akun pembayaran diatur di satu halaman masing-masing.
            $entry->log_name === LoyaltyTierController::LOG => route('admin.loyalty-tiers.index'),
            $entry->log_name === PaymentSettingsHistory::LOG => route('admin.payment-settings.index'),
            default => null,
        };
    }

    /**
     * Perubahan yang bisa dibaca apa adanya, misalnya "Harga normal: Rp450.000 → Rp475.000". Log harga dan jatah
     * menyimpan nilai lama dan baru per malam, yang ditampilkan komponennya sendiri, jadi tidak ikut di sini.
     *
     * @return list<string>
     */
    public static function changes(Activity $entry): array
    {
        $changes = $entry->getProperty('changes');

        return is_array($changes) ? array_values(array_filter($changes, is_string(...))) : [];
    }

    /**
     * Malam yang berubah pada catatan harga dan jatah (App\Domain\Inventory\NightlyRates), dikelompokkan menurut nilai
     * lama dan barunya supaya ubah massal sampai 366 malam tetap terbaca. Kelompok urut menurut malam pertamanya, dan
     * tanggalnya diringkas per bulan, misalnya "14–15, 17 Des 2026; 4 Jan 2027".
     *
     * @return list<array{change: string, nights: int, dates: string}>
     */
    public static function nightlyChangeGroups(Activity $entry): array
    {
        $groups = [];

        foreach ((array) $entry->getProperty('changes', []) as $change) {
            $date = is_array($change) ? ($change['date'] ?? null) : null;

            if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                continue;
            }

            $groups[self::nightlyValue($change['from'] ?? null).' → '.self::nightlyValue($change['to'] ?? null)][] = $date;
        }

        $result = [];

        foreach ($groups as $change => $dates) {
            $dates = array_values(array_unique($dates));
            sort($dates);
            $result[] = ['change' => (string) $change, 'nights' => count($dates), 'dates' => self::nightList($dates)];
        }

        return $result;
    }

    /**
     * Nilai satu malam pada catatan harga dan jatah: harganya dan jatahnya, atau "belum diatur" bila malam itu tidak
     * punya tarif.
     */
    public static function nightlyValue(mixed $value): string
    {
        if (! is_array($value) || ! is_numeric($value['price'] ?? null) || ! is_numeric($value['allotment'] ?? null)) {
            return 'belum diatur';
        }

        return Money::rupiah((int) $value['price']).', jatah '.(int) $value['allotment'];
    }

    /**
     * Tanggal per bulan, dengan malam berurutan diringkas jadi rentang: "14–15, 17 Des 2026; 4 Jan 2027".
     *
     * @param  list<string>  $dates  Y-m-d, urut dan tanpa kembar
     */
    private static function nightList(array $dates): string
    {
        $months = [];

        foreach ($dates as $date) {
            $months[substr($date, 0, 7)][] = (int) substr($date, 8, 2);
        }

        $parts = [];

        foreach ($months as $month => $days) {
            $runs = [];
            $start = $previous = $days[0];

            foreach (array_slice($days, 1) as $day) {
                if ($day !== $previous + 1) {
                    $runs[] = $start === $previous ? (string) $start : $start.'–'.$previous;
                    $start = $day;
                }

                $previous = $day;
            }

            $runs[] = $start === $previous ? (string) $start : $start.'–'.$previous;
            $parts[] = implode(', ', $runs).' '.CarbonImmutable::parse($month.'-01')->translatedFormat('M Y');
        }

        return implode('; ', $parts);
    }

    private static function roomUrl(Activity $entry, Room $room, bool $here): ?string
    {
        if ($room->trashed() || ! $here) {
            return null;
        }

        return $entry->log_name === RoomRateSheet::LOG
            ? route('admin.rates.index', ['room' => $room->id] + self::month($entry))
            : route('admin.rooms.edit', ['room' => $room->id]);
    }

    /**
     * Bulan kalender yang memuat malam pertama yang berubah.
     *
     * @return array{month?: string}
     */
    private static function month(Activity $entry): array
    {
        $changes = $entry->getProperty('changes');
        $date = is_array($changes) && is_array($changes[0] ?? null) ? ($changes[0]['date'] ?? null) : null;

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? ['month' => substr($date, 0, 7)] : [];
    }
}
