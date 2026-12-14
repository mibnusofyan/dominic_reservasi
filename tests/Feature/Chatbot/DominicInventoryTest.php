<?php

declare(strict_types=1);

use App\Domain\Catalog\Facility;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\WhatsApp\DominicInventory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 00:01', 'Asia/Jakarta'));
    ChatbotInventory::seed();
    $this->inventory = app(DominicInventory::class);
});

it('membatasi data publik dan pilihan lama ke kamar aktif Dominic', function (): void {
    Facility::query()->create(['hotel_id' => 1, 'name' => 'Lobi DM']);
    Facility::query()->create(['hotel_id' => 2, 'name' => 'Lobi COR']);
    $catalog = $this->inventory->catalog();
    expect($catalog['facilities'])->toBe(['Lobi DM'])
        ->and(array_column($catalog['rooms'], 'id'))->toBe([101, 102, 103, 104])
        ->and($this->inventory->catalog(101)['rooms'])->toBe([$catalog['rooms'][0]]);
    Room::query()->whereKey(101)->update(['is_active' => false]);
    foreach ([101, 201] as $id) {
        expect($this->inventory->catalog($id)['rooms'])->toBe([])
            ->and($this->inventory->search('2026-12-12', '2026-12-14', 2, 4, $id)['variants'])->toBe([]);
    }
    Hotel::query()->whereKey(1)->update(['is_active' => false]);
    expect(fn () => $this->inventory->catalog())->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->inventory->search('2026-12-12', '2026-12-14', 2, 4))->toThrow(ModelNotFoundException::class);
});

it('menyamakan empat status dengan pencarian aplikasi dan memisahkan subtotal extra bed', function (): void {
    $query = ['hotel_id' => 1, 'check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4];
    $reference = collect($this->getJson('/api/mobile/v1/availability?'.http_build_query($query))->assertOk()->json('data'))->keyBy('id');
    $search = $this->inventory->search('2026-12-12', '2026-12-14', 2, 4, extraBeds: 2);
    $variants = collect($search['variants'])->keyBy('id');
    expect($search['nights'])->toBe(2)
        ->and($variants->pluck('status', 'id')->all())->toBe($reference->pluck('status', 'id')->all())
        ->and($variants[101]['subtotal_idr'])->toBe($reference[101]['subtotal'])->toBe(1_500_000)
        ->and($variants[101]['extra_bed'])->toBe(['status' => 'available', 'subtotal_idr' => 900_000]);
    foreach ([102, 103, 104] as $id) {
        expect($variants[$id]['subtotal_idr'])->toBeNull();
    }
    expect($this->inventory->search('2026-12-12', '2026-12-14', 1, 1, 104, 1)['variants'][0]['extra_bed']['status'])->toBe('not_allowed')
        ->and($this->inventory->search('2026-12-12', '2026-12-14', 2, 4, 101, 3)['variants'][0]['extra_bed'])->toBe(['status' => 'unavailable', 'subtotal_idr' => null]);
});

it('menolak tanggal dan jumlah tidak valid', function (string $in, string $out, int $rooms, int $guests): void {
    expect(fn () => $this->inventory->search($in, $out, $rooms, $guests))->toThrow(ValidationException::class);
})->with([
    ['2026-12-11', '2026-12-13', 1, 1], ['2026-12-12', '2026-12-12', 1, 1],
    ['2026-12-15', '2026-12-14', 1, 1], ['2026-12-12', '2027-02-30', 1, 1],
    ['2026-12-12', '2026-12-14', 0, 1], ['2026-12-12', '2026-12-14', 1, 0],
]);

it('mengarahkan permintaan melebihi batas konfigurasi ke admin', function (): void {
    config(['booking.max_nights' => 2, 'booking.max_rooms' => 2, 'booking.max_guests' => 4, 'booking.max_extrabeds' => 2]);
    foreach ([['2026-12-15', 2, 4, 0], ['2026-12-14', 3, 4, 0], ['2026-12-14', 2, 5, 0], ['2026-12-14', 2, 4, 3]] as [$out, $rooms, $guests, $beds]) {
        expect($this->inventory->search('2026-12-12', $out, $rooms, $guests, extraBeds: $beds)['status'])->toBe('contact_admin');
    }
});
