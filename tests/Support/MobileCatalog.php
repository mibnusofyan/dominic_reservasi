<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Data katalog tetap untuk contoh kontrak API mobile (tests/Fixtures/api/mobile/v1). Semua id ditulis eksplisit, karena
 * auto-increment MariaDB tidak ikut mundur saat transaksi tes dibatalkan, dan gambar ditulis langsung sebagai baris media
 * dengan ukuran turunan yang sudah "jadi", supaya alamatnya sama di setiap run tanpa memproses gambar.
 *
 * Dipakai dengan waktu dibekukan pada 30 November 2026 09.00 WIB: malam ini 30 November, masa menginap contoh 4–6
 * Desember 2026.
 */
final class MobileCatalog
{
    public static function seed(): void
    {
        $hotel = Hotel::factory()->withDomain('dominic.example.test')->create([
            'id' => 1,
            'code' => 'DM',
            'name' => 'Dominic Hotel Purwokerto',
            'address' => 'Jl. Kom. Bambang Suprapto No. 39-41, Purwokerto',
            'email' => 'info@dominic.example.test',
            'phone' => '(0281) 631331',
            'mobile_phone' => '0812-2700-1234',
            'maps_url' => 'https://maps.example.test/dominic',
            'social_links' => ['instagram' => ['url' => 'https://instagram.com/dominichotel', 'label' => '@dominichotel']],
            'offers_pickup' => true,
        ]);
        self::image($hotel, Hotel::LOGO, 9001, 'logo-dm.png');
        self::image($hotel, Hotel::PHOTO, 9002, 'lobby.jpg');

        $content = HotelContent::query()->create([
            'hotel_id' => $hotel->id,
            'overview_title' => ['id' => 'Tentang Dominic', 'en' => 'About Dominic'],
            'overview_description' => [
                'id' => '<p>Hotel di pusat kota Purwokerto.</p><p>Lima menit dari alun-alun.</p>',
                'en' => '<p>A hotel in the heart of Purwokerto.</p><p>Five minutes from the town square.</p>',
            ],
        ]);
        self::image($content, 'overview', 9003, 'tampak-depan.jpg');

        $facility = Facility::query()->forceCreate(['id' => 101, 'hotel_id' => $hotel->id, 'name' => 'Kolam Renang', 'description' => '<p>Buka pukul 06.00–20.00.</p>', 'sort_order' => 1]);
        self::image($facility, 'image', 9004, 'kolam.jpg');

        $type = RoomType::query()->forceCreate(['id' => 201, 'hotel_id' => $hotel->id, 'name' => 'Deluxe', 'sort_order' => 1]);
        $double = Room::query()->forceCreate([
            'id' => 11,
            'hotel_id' => $hotel->id,
            'room_type_id' => $type->id,
            'name' => 'Deluxe Double',
            'description' => '<p>Luas 28 m², jendela menghadap kota.</p>',
            'capacity' => 2,
            'bed_type' => BedType::Double,
            'includes_breakfast' => true,
            'has_wifi' => true,
            'allows_extrabed' => true,
            'base_price' => 500_000,
            'total_units' => 5,
            'sort_order' => 1,
        ]);
        self::image($double, 'images', 9005, 'deluxe-1.jpg');
        self::image($double, 'images', 9006, 'deluxe-2.jpg', order: 2);
        $twin = Room::query()->forceCreate([
            'id' => 12,
            'hotel_id' => $hotel->id,
            'room_type_id' => $type->id,
            'name' => 'Deluxe Twin',
            'description' => null,
            'capacity' => 2,
            'bed_type' => BedType::Twin,
            'has_wifi' => true,
            'base_price' => 480_000,
            'total_units' => 5,
            'sort_order' => 2,
        ]);

        // Malam ini Deluxe Double punya tarif, Deluxe Twin belum (katalog memakai harga normal). Untuk 4–6 Desember,
        // Deluxe Double tersedia dan jatah Deluxe Twin habis.
        ratesFrom($double, today()->toImmutable(), [450_000]);
        ratesFrom($double, today()->toImmutable()->addDays(4), [450_000, 480_000], allotment: 3);
        ratesFrom($twin, today()->toImmutable()->addDays(4), [430_000, 430_000], allotment: 0);

        foreach (['2026-12-04' => 150_000, '2026-12-05' => 175_000] as $date => $price) {
            ExtrabedRate::query()->create(['hotel_id' => $hotel->id, 'date' => $date, 'price' => $price, 'allotment' => 3]);
        }

        $package = Package::query()->forceCreate(['id' => 301, 'hotel_id' => $hotel->id, 'name' => 'Paket Bulan Madu', 'description' => '<p>Dua malam di kamar Deluxe dengan makan malam romantis dan dekorasi bunga.</p>', 'sort_order' => 1]);
        self::image($package, 'image', 9007, 'bulan-madu.jpg');
        Promo::query()->forceCreate(['id' => 401, 'hotel_id' => $hotel->id, 'name' => 'Hemat Akhir Pekan', 'description' => 'Potongan 10% setiap Sabtu.', 'sort_order' => 1]);

        $event = Event::query()->forceCreate(['id' => 501, 'hotel_id' => $hotel->id, 'title' => 'Malam Tahun Baru', 'content' => '<p>Pesta kembang api di rooftop.</p>', 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-01']);
        self::image($event, 'image', 9008, 'tahun-baru.jpg');

        $rooms = GalleryCategory::query()->forceCreate(['id' => 601, 'hotel_id' => $hotel->id, 'parent_id' => null, 'name' => 'Kamar', 'sort_order' => 1]);
        $deluxe = GalleryCategory::query()->forceCreate(['id' => 602, 'hotel_id' => $hotel->id, 'parent_id' => $rooms->id, 'name' => 'Deluxe', 'sort_order' => 1]);
        $photo = GalleryItem::query()->forceCreate(['id' => 701, 'hotel_id' => $hotel->id, 'gallery_category_id' => $deluxe->id, 'title' => 'Kamar Deluxe', 'sort_order' => 1]);
        self::image($photo, 'image', 9009, 'galeri-deluxe.jpg');
        $corridor = GalleryItem::query()->forceCreate(['id' => 702, 'hotel_id' => $hotel->id, 'gallery_category_id' => $rooms->id, 'title' => 'Lorong', 'sort_order' => 1]);
        self::image($corridor, 'image', 9010, 'lorong.jpg');

        $member = Member::factory()->create(['id' => 801, 'first_name' => 'Rina', 'last_name' => 'Wulandari']);
        $booking = bookNights($double, ['2026-10-10', '2026-10-11'], 1, BookingStatus::Paid, member: $member);
        Review::query()->forceCreate([
            'id' => 1001,
            'booking_id' => $booking->id,
            'member_id' => $member->id,
            'hotel_id' => $hotel->id,
            'rating' => 5,
            'comment' => 'Kamarnya bersih dan sarapannya enak.',
            'status' => ReviewStatus::Published,
            'reply' => 'Terima kasih, Kak Rina. Sampai jumpa lagi!',
            'replied_at' => '2026-10-15 10:00:00',
            'published_at' => '2026-10-14 08:00:00',
        ]);
    }

    /**
     * Gambar yang ukuran turunannya sudah dibuat, tanpa berkas sungguhan: alamatnya hanya dibentuk dari baris media.
     *
     * @param  HasMedia&Model  $model
     */
    private static function image(HasMedia $model, string $collection, int $id, string $fileName, int $order = 1): void
    {
        (new Media)->forceFill([
            'id' => $id,
            'model_type' => $model->getMorphClass(),
            'model_id' => $model->getKey(),
            'collection_name' => $collection,
            'name' => pathinfo($fileName, PATHINFO_FILENAME),
            'file_name' => $fileName,
            'mime_type' => str_ends_with($fileName, '.png') ? 'image/png' : 'image/jpeg',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 1024,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => ['thumb' => true, 'large' => true],
            'responsive_images' => [],
            'order_column' => $order,
        ])->save();
    }
}
