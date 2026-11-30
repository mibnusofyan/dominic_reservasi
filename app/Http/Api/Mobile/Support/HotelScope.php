<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Hotel yang dilayani API mobile (keputusan M-03): hotel aktif, sama dengan pencarian situs, dan bila MOBILE_HOTELS diisi
 * hanya hotel dengan kode itu. Hotel di luar cakupan diperlakukan seperti tidak ada: alamatnya dan isinya (kamar, paket,
 * promo, acara) dijawab 404, dan filter hotel_id yang menyebutnya ditolak dengan 422.
 */
final class HotelScope
{
    /**
     * @return Builder<Hotel>
     */
    public function query(): Builder
    {
        /** @var list<string> $codes */
        $codes = (array) config('mobile.hotels');

        return Hotel::query()
            ->where('is_active', true)
            ->when($codes !== [], fn (Builder $query) => $query->whereIn('code', $codes));
    }

    /**
     * Hotel dalam cakupan, urut id seperti daftar hotel situs grup.
     *
     * @param  list<string>  $with  relasi yang dimuat sekaligus
     * @return Collection<int, Hotel>
     */
    public function hotels(array $with = []): Collection
    {
        return $this->query()->with($with)->orderBy('id')->get();
    }

    /**
     * Satu hotel dalam cakupan; selain itu 404.
     */
    public function find(int $id): Hotel
    {
        return $this->query()->whereKey($id)->first() ?? throw new ApiError(ErrorCode::NotFound);
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values($this->query()->orderBy('id')->get(['id'])->map(fn (Hotel $hotel): int => $hotel->id)->all());
    }

    /**
     * Aturan validasi filter hotel_id: kosong, atau id hotel dalam cakupan.
     *
     * @return list<string|In>
     */
    public function rule(): array
    {
        return ['nullable', 'integer', Rule::in($this->ids())];
    }
}
