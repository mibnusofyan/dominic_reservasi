<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use App\Domain\Staff\Staff;
use App\Support\Gallery;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan data hotel di tabel activity_log: siapa menambah hotel, mengubah datanya, gambarnya, domainnya, atau
 * statusnya. Perubahan dicatat sebagai daftar yang bisa dibaca, misalnya "Telepon: A → B" atau "Domain ditambahkan: x".
 * Hotelnya juga disimpan sebagai properti hotel_id, seperti log lain, untuk saringan hotel di log aktivitas.
 *
 * @phpstan-type Snapshot array{name: string, description: string|null, address: string|null, email: string|null,
 *     reservation_email: string|null, phone: string|null, mobile_phone: string|null, staff_whatsapp_number: string|null,
 *     maps_url: string|null, social_links: array<string, array{url: string, label: string|null}>, offers_pickup: bool,
 *     is_active: bool, logo: int|null, photo: int|null}
 */
final class HotelHistory
{
    public const string LOG = 'hotels';

    /** Isian singkat yang dicatat beserta nilai lama dan barunya. */
    private const array SHOWN = [
        'email' => 'Email',
        'reservation_email' => 'Email reservasi',
        'phone' => 'Telepon',
        'mobile_phone' => 'Ponsel dan WhatsApp',
        'staff_whatsapp_number' => 'WhatsApp petugas',
    ];

    /** Isian panjang yang cukup dicatat bahwa isinya berubah. */
    private const array CHANGED = [
        'description' => 'Deskripsi diubah',
        'address' => 'Alamat diubah',
        'maps_url' => 'Tautan Google Maps diubah',
        'social_links' => 'Media sosial diubah',
    ];

    /**
     * @param  list<string>  $changes
     */
    public function record(Hotel $hotel, HotelEvent $event, Staff $actor, array $changes = []): void
    {
        activity(self::LOG)
            ->performedOn($hotel)
            ->causedBy($actor)
            ->event($event->value)
            ->withProperties(['hotel_id' => $hotel->id] + ($changes === [] ? [] : ['changes' => $changes]))
            ->log($event->description());
    }

    /**
     * Catatan terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function of(Hotel $hotel, int $limit = 20): Collection
    {
        return Activity::query()->inLog(self::LOG)->forSubject($hotel)->with('causer')->latest('id')->limit($limit)->get();
    }

    /**
     * Nilai yang dibandingkan untuk catatan perubahan. Gambar dibaca langsung dari database.
     *
     * @return Snapshot
     */
    public static function snapshot(Hotel $hotel): array
    {
        return [
            'name' => $hotel->name,
            'description' => $hotel->description,
            'address' => $hotel->address,
            'email' => $hotel->email,
            'reservation_email' => $hotel->reservation_email,
            'phone' => $hotel->phone,
            'mobile_phone' => $hotel->mobile_phone,
            'staff_whatsapp_number' => $hotel->staff_whatsapp_number,
            'maps_url' => $hotel->maps_url,
            'social_links' => $hotel->socialLinks(),
            'offers_pickup' => $hotel->offers_pickup,
            'is_active' => $hotel->is_active,
            'logo' => self::imageId($hotel, Hotel::LOGO),
            'photo' => self::imageId($hotel, Hotel::PHOTO),
        ];
    }

    /**
     * @param  Snapshot  $before
     * @param  Snapshot  $after
     * @return list<string>
     */
    public static function changes(array $before, array $after): array
    {
        $changes = [];

        if ($before['name'] !== $after['name']) {
            $changes[] = 'Nama: '.$before['name'].' → '.$after['name'];
        }
        foreach (self::SHOWN as $field => $label) {
            if ($before[$field] !== $after[$field]) {
                $changes[] = $label.': '.($before[$field] ?? '—').' → '.($after[$field] ?? '—');
            }
        }
        foreach (self::CHANGED as $field => $text) {
            if ($before[$field] !== $after[$field]) {
                $changes[] = $text;
            }
        }
        if ($before['offers_pickup'] !== $after['offers_pickup']) {
            $changes[] = $after['offers_pickup'] ? 'Penjemputan ditawarkan' : 'Penjemputan tidak lagi ditawarkan';
        }
        if ($before['is_active'] !== $after['is_active']) {
            $changes[] = $after['is_active'] ? 'Diaktifkan' : 'Dinonaktifkan';
        }

        return array_values(array_filter([
            ...$changes,
            self::imageChange('Logo', $before['logo'], $after['logo']),
            self::imageChange('Foto utama', $before['photo'], $after['photo']),
        ]));
    }

    private static function imageChange(string $label, ?int $before, ?int $after): ?string
    {
        return match (true) {
            $before === $after => null,
            $before === null => $label.' ditambahkan',
            $after === null => $label.' dihapus',
            default => $label.' diganti',
        };
    }

    private static function imageId(Hotel $hotel, string $collection): ?int
    {
        $media = Gallery::images($hotel, $collection)->first();

        return $media === null ? null : (int) $media->getKey();
    }
}
