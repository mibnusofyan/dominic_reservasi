<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Http\Api\Mobile\Requests\PageRequest;
use App\Http\Api\Mobile\Requests\StayRequest;
use App\Http\Api\Mobile\Resources\ContentResource;
use App\Http\Api\Mobile\Resources\HotelResource;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\HotelRatings;
use App\Http\Api\Mobile\Support\HotelScope;
use App\Http\Api\Mobile\Support\ImageSet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Hotel dan isi halamannya (KONTRAK-API.md §3.2, §3.6–§3.8). Hotel di luar cakupan (HotelScope) dijawab 404.
 */
final class HotelController
{
    public function __construct(
        private readonly HotelScope $scope,
        private readonly RoomListing $rooms,
    ) {}

    public function index(): JsonResponse
    {
        $hotels = $this->scope->hotels(['media']);
        $ratings = HotelRatings::for($hotels->map(fn (Hotel $hotel): int => $hotel->id)->all());

        return ApiResponse::ok($hotels->map(fn (Hotel $hotel): array => HotelResource::summary(
            $hotel,
            $ratings[$hotel->id],
            self::priceFrom($this->rooms->forHotel($hotel, today())),
        ))->values()->all());
    }

    public function show(int $hotel): JsonResponse
    {
        $model = $this->scope->find($hotel)->load(['media', 'domains', 'content.media']);
        $rooms = $this->rooms->forHotel($model, today());
        $facilities = Facility::query()->where('hotel_id', $model->id)->with('media')->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::ok(HotelResource::detail(
            $model,
            HotelRatings::for([$model->id])[$model->id],
            self::priceFrom($rooms),
            $rooms->count(),
            $facilities,
        ));
    }

    /**
     * Galeri: kategori utama yang punya foto, masing-masing dengan foto miliknya lebih dulu, lalu foto setiap
     * subkategorinya, seperti halaman galeri situs.
     */
    public function gallery(int $hotel): JsonResponse
    {
        $model = $this->scope->find($hotel);
        $categories = GalleryCategory::query()
            ->where('hotel_id', $model->id)
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $photos = GalleryItem::query()
            ->whereIn('gallery_category_id', $categories->flatMap(fn (GalleryCategory $category) => $category->children->modelKeys())->concat($categories->modelKeys()))
            ->with('media')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('gallery_category_id');

        $data = [];
        foreach ($categories as $category) {
            $items = [];
            foreach ((new Collection([$category]))->concat($category->children) as $section) {
                foreach ($photos->get($section->id, []) as $photo) {
                    $image = ImageSet::first($photo->imageSet('image'));
                    if ($image !== null) {
                        $items[] = [
                            'id' => $photo->id,
                            'title' => $photo->title,
                            'subcategory' => $section->is($category) ? null : $section->name,
                            'image' => $image,
                        ];
                    }
                }
            }

            if ($items !== []) {
                $data[] = ['id' => $category->id, 'name' => $category->name, 'photos' => $items];
            }
        }

        return ApiResponse::ok($data);
    }

    /**
     * Ulasan yang sudah ditampilkan staf, terbaru lebih dulu seperti beranda situs, dengan ringkasan rating hotel.
     */
    public function reviews(PageRequest $request, int $hotel): JsonResponse
    {
        $model = $this->scope->find($hotel);
        $page = $request->page();
        $perPage = $request->perPage();
        $query = Review::query()->where('hotel_id', $model->id)->where('status', ReviewStatus::Published);
        $total = (clone $query)->count();
        $reviews = $query->with(['member', 'booking'])->latest('id')->forPage($page, $perPage)->get();

        return ApiResponse::ok($reviews->map(ContentResource::review(...))->values()->all(), [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'rating' => HotelRatings::for([$model->id])[$model->id],
        ]);
    }

    /**
     * Harga dan sisa extrabed hotel untuk satu masa menginap.
     */
    public function extrabed(StayRequest $request, int $hotel, ExtrabedStock $stock): JsonResponse
    {
        $model = $this->scope->find($hotel);
        $stay = $request->stay();

        return ApiResponse::ok(ContentResource::extrabed($stock->check($model->id, $stay, 1), $stay));
    }

    /**
     * Harga malam ini termurah di antara kamar aktif hotel, atau null bila belum ada kamar berharga.
     *
     * @param  Collection<int, Room>  $rooms  dari RoomListing, dengan atribut nightly_price
     */
    private static function priceFrom(Collection $rooms): ?int
    {
        $prices = $rooms->map(fn (Room $room): int => (int) $room->getAttribute('nightly_price'))->filter(fn (int $price): bool => $price > 0);

        return $prices->isEmpty() ? null : (int) $prices->min();
    }
}
