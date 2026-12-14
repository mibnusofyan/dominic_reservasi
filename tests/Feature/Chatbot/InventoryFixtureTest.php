<?php

declare(strict_types=1);

use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\AvailabilityStatus;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Inventory\Stay;
use Carbon\CarbonImmutable;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00', 'Asia/Jakarta'));
    ChatbotInventory::seed();
});

it('membedakan tarif dua hotel dengan nama kamar sama dan keempat status kamar Dominic', function (): void {
    $params = ['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4];
    $url = '/api/mobile/v1/availability?'.http_build_query($params);
    $dm = collect($this->getJson($url.'&hotel_id=1')->assertOk()->json('data'))->keyBy('id');
    $cor = collect($this->getJson($url.'&hotel_id=2')->assertOk()->json('data'))->keyBy('id');

    expect($dm->keys()->sort()->values()->all())->toBe([101, 102, 103, 104])
        ->and($cor->keys()->sort()->values()->all())->toBe([201, 202])
        ->and($dm[101])->toMatchArray(['name' => 'Deluxe Double', 'status' => 'available', 'units_left' => 2, 'subtotal' => 1_500_000])
        ->and($cor[201])->toMatchArray(['name' => 'Deluxe Double', 'status' => 'available', 'units_left' => 4, 'subtotal' => 660_000])
        ->and($dm[102])->toMatchArray(['status' => 'sold_out', 'units_left' => 0])
        ->and($dm[103])->toMatchArray(['status' => 'rate_not_set', 'subtotal' => null])
        ->and($dm[104]['status'])->toBe('too_small');

    $dmHotel = Hotel::query()->findOrFail(1);
    expect(app(RoomListing::class)->find($dmHotel, 201, CarbonImmutable::parse('2026-12-12')))->toBeNull();
});

it('menghitung extra bed per malam per hotel serta memeriksa stok, tarif dan izin varian', function (): void {
    $start = CarbonImmutable::parse('2026-12-12');
    $stay = new Stay($start, 2, 2, 4);
    $stock = app(ExtrabedStock::class);
    $dm = $stock->check(1, $stay, 2);
    $cor = $stock->check(2, $stay, 2);
    $hotel = Hotel::query()->findOrFail(1);
    $rooms = app(RoomListing::class);

    expect($dm->isAvailable())->toBeTrue()
        ->and($dm->unitsLeft)->toBe(2)
        ->and($dm->total())->toBe(900_000)
        ->and($cor->isAvailable())->toBeTrue()
        ->and($cor->unitsLeft)->toBe(5)
        ->and($cor->total())->toBe(350_000)
        ->and($stock->check(1, $stay, 3)->isAvailable())->toBeFalse()
        ->and($stock->check(1, new Stay($start->addDays(2), 2, 1, 1), 1)->isAvailable())->toBeFalse()
        ->and($rooms->find($hotel, 101, $start)->allows_extrabed)->toBeTrue()
        ->and($rooms->find($hotel, 104, $start)->allows_extrabed)->toBeFalse();
});

it('mengubah hasil ketika tamu mengubah tanggal atau jumlah tamu', function (): void {
    $start = CarbonImmutable::parse('2026-12-12');
    $hotel = Hotel::query()->findOrFail(1);
    $listing = app(RoomListing::class);
    $deluxe = $listing->find($hotel, 101, $start);
    $solo = $listing->find($hotel, 104, $start);
    $search = app(AvailabilitySearch::class);

    expect($search->forRoom($deluxe, new Stay($start, 1, 2, 4))->roomSubtotal())->toBe(600_000)
        ->and($search->forRoom($deluxe, new Stay($start, 3, 2, 4))->status)->toBe(AvailabilityStatus::SoldOut)
        ->and($search->forRoom($solo, new Stay($start, 2, 1, 1))->isAvailable())->toBeTrue();
});
