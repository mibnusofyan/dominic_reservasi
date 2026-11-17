@props(['result', 'url', 'hotelName' => null, 'heading' => 'h2'])

@php
    use App\Domain\Inventory\AvailabilityStatus;
    use App\Support\Money;

    $room = $result->room;
    $stay = $result->stay;
    $image = $room->imageUrl('images', 'thumb');
    $subtotal = $result->roomSubtotal();
@endphp

{{-- Kartu hasil pencarian. Seluruh kartu bisa diklik lewat satu tautan di judul (pola "stretched link"). --}}
<article @class([
    'relative flex h-full flex-col overflow-hidden rounded-sm border transition-shadow focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md',
    'border-stone-200 bg-white' => $result->isAvailable(),
    'border-stone-200 bg-stone-50' => ! $result->isAvailable(),
])>
    @if ($image)
        <img src="{{ $image }}" alt="" loading="lazy" @class(['aspect-[4/3] w-full object-cover', 'opacity-60' => ! $result->isAvailable()])>
    @else
        <div class="aspect-[4/3] w-full bg-stone-200" aria-hidden="true"></div>
    @endif

    <div class="flex flex-1 flex-col p-5">
        @if ($hotelName)
            <p class="text-xs font-black tracking-wide text-brand-600 uppercase">{{ $hotelName }}</p>
        @endif
        <{{ $heading }} class="font-display text-lg font-medium text-stone-800">
            <a href="{{ $url }}" class="after:absolute after:inset-0 hover:text-brand-600 focus-visible:outline-none">{{ $room->name }}</a>
        </{{ $heading }}>

        <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-stone-600">
            <li>{{ trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]) }}</li>
            <li>{{ __('site.rooms.bed.'.$room->bed_type->value) }}</li>
            @if ($room->includes_breakfast)
                <li>{{ __('site.rooms.breakfast') }}</li>
            @endif
        </ul>

        <div class="mt-auto pt-5">
            @switch ($result->status)
                @case (AvailabilityStatus::Available)
                    @if ($subtotal < $result->normalSubtotal())
                        <p class="text-sm text-stone-500">
                            <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                            <s>{{ Money::rupiah($result->normalSubtotal()) }}</s>
                        </p>
                    @endif
                    <p class="font-display text-xl font-bold text-stone-800">{{ Money::rupiah((int) $subtotal) }}</p>
                    <p class="text-xs text-stone-500">
                        {{ __('site.search.total_for', [
                            'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
                            'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
                        ]) }}
                    </p>
                    @break
                @case (AvailabilityStatus::TooSmall)
                    <p class="text-sm leading-relaxed text-stone-700">
                        {{ __('site.search.status.too_small', [
                            'capacity' => trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]),
                            'guests' => trans_choice('site.rooms.guests', $stay->guests, ['count' => $stay->guests]),
                            'rooms' => $result->minimumRooms(),
                        ]) }}
                    </p>
                    @break
                @default
                    <p class="text-sm font-bold text-stone-600">{{ __('site.search.status.'.$result->status->value) }}</p>
            @endswitch
        </div>
    </div>
</article>
