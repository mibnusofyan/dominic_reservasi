@props(['result'])

@php
    use App\Domain\Inventory\AvailabilityStatus;
    use App\Support\Money;
    use App\Support\StaySearch;
    use Carbon\CarbonImmutable;

    $stay = $result->stay;
    $room = $result->room;
    $subtotal = (int) $result->roomSubtotal();
@endphp

{{-- Ketersediaan dan rincian harga satu kamar untuk masa menginap yang dicari. --}}
@if ($result->isAvailable())
    @if ($subtotal < $result->normalSubtotal())
        <p class="text-sm text-stone-500">
            <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
            <s>{{ Money::rupiah($result->normalSubtotal()) }}</s>
        </p>
    @endif
    <p class="font-display text-3xl font-bold text-stone-800">{{ Money::rupiah($subtotal) }}</p>
    <p class="text-sm text-stone-500">
        {{ __('site.search.total_for', [
            'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
            'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
        ]) }}
    </p>

    <h2 class="mt-5 text-sm font-bold text-stone-700">{{ __('site.search.breakdown') }}</h2>
    <dl class="mt-2 divide-y divide-stone-200 border-y border-stone-200 text-sm">
        @foreach ($result->nightlyPrices as $date => $price)
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-stone-600">{{ CarbonImmutable::parse($date)->translatedFormat('D, j M Y') }}</dt>
                <dd class="text-stone-800">{{ Money::rupiah($price) }}</dd>
            </div>
        @endforeach
        <div class="flex justify-between gap-4 py-2 font-bold">
            <dt class="text-stone-700">{{ __('site.search.total_rooms', ['rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms])]) }}</dt>
            <dd class="text-stone-800">{{ Money::rupiah($subtotal) }}</dd>
        </div>
    </dl>

    {{-- Checkout meminta member masuk lebih dulu, lalu kembali ke halaman checkout ini. --}}
    <a href="{{ route('checkout.create', ['room' => $room->id] + StaySearch::query($stay)) }}" class="btn-brand mt-5 block w-full text-center">
        {{ __('site.checkout.book') }}
    </a>
@else
    <p role="status" class="rounded-sm border border-stone-200 bg-stone-50 px-4 py-3 text-sm leading-relaxed text-stone-700">
        @if ($result->status === AvailabilityStatus::TooSmall)
            {{ __('site.search.status.too_small', [
                'capacity' => trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]),
                'guests' => trans_choice('site.rooms.guests', $stay->guests, ['count' => $stay->guests]),
                'rooms' => $result->minimumRooms(),
            ]) }}
        @else
            {{ __('site.search.status.'.$result->status->value) }}
        @endif
    </p>
@endif
