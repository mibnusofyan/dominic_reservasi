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

{{-- Ketersediaan dan rincian harga satu kamar untuk masa menginap yang dicari, seperti kartu pemesanan Airbnb. --}}
@if ($result->isAvailable())
    <p class="flex flex-wrap items-baseline gap-x-2">
        @if ($subtotal < $result->normalSubtotal())
            <span class="text-base text-muted">
                <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                <s>{{ Money::rupiah($result->normalSubtotal()) }}</s>
            </span>
        @endif
        <span class="text-[1.375rem] leading-tight font-bold tracking-[-0.01em] text-ink">{{ Money::rupiah($subtotal) }}</span>
    </p>
    <p class="mt-0.5 text-sm text-muted">
        {{ __('site.search.total_for', [
            'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
            'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
        ]) }}
    </p>

    {{-- Checkout meminta member masuk lebih dulu, lalu kembali ke halaman checkout ini. --}}
    <a href="{{ route('checkout.create', ['room' => $room->id] + StaySearch::query($stay)) }}" class="btn-brand btn-lg btn-block mt-5">
        {{ __('site.checkout.book') }}
    </a>

    <h2 class="mt-6 text-sm font-semibold text-ink">{{ __('site.search.breakdown') }}</h2>
    <dl class="mt-2 space-y-2.5 text-[0.9375rem]">
        @foreach ($result->nightlyPrices as $date => $price)
            <div class="flex justify-between gap-4">
                <dt class="text-ink-soft underline decoration-line underline-offset-2">{{ CarbonImmutable::parse($date)->translatedFormat('D, j M Y') }}</dt>
                <dd class="text-ink-soft">{{ Money::rupiah($price) }}</dd>
            </div>
        @endforeach
        <div class="mt-4 flex justify-between gap-4 border-t border-line pt-4 font-semibold">
            <dt class="text-ink">{{ __('site.search.total_rooms', ['rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms])]) }}</dt>
            <dd class="text-ink">{{ Money::rupiah($subtotal) }}</dd>
        </div>
    </dl>
@else
    <p role="status" class="alert alert-warning">
        <x-site.icon name="info" class="mt-0.5 size-4.5" />
        <span>
            @if ($result->status === AvailabilityStatus::TooSmall)
                {{ __('site.search.status.too_small', [
                    'capacity' => trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]),
                    'guests' => trans_choice('site.rooms.guests', $stay->guests, ['count' => $stay->guests]),
                    'rooms' => $result->minimumRooms(),
                ]) }}
            @else
                {{ __('site.search.status.'.$result->status->value) }}
            @endif
        </span>
    </p>
@endif
