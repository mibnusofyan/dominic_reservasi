@props(['room', 'heading' => 'h3', 'checkIn' => null, 'stay' => null])

@php
    use App\Support\CheckInDate;
    use App\Support\Money;
    use App\Support\StaySearch;

    $image = $room->imageUrl('images', 'thumb');
    $discounted = $room->nightly_price < $room->base_price;
    // Pencarian yang sedang dibuka ikut dibawa ke detail kamar.
    $url = $stay !== null
        ? route('rooms.show', ['room' => $room->urlKey()] + StaySearch::query($stay))
        : route('rooms.show', array_filter([
            'room' => $room->urlKey(),
            'check_in' => $checkIn ? CheckInDate::queryValue($checkIn) : null,
        ]));
@endphp

{{-- Seluruh kartu bisa diklik lewat satu tautan di judul (pola "stretched link"). --}}
<article class="relative flex h-full flex-col overflow-hidden rounded-sm border border-stone-200 bg-white transition-shadow focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md">
    @if ($image)
        <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
    @else
        <div class="aspect-[4/3] w-full bg-stone-200" aria-hidden="true"></div>
    @endif

    <div class="flex flex-1 flex-col p-5">
        <{{ $heading }} class="font-display text-lg font-medium text-stone-800">
            <a href="{{ $url }}" class="after:absolute after:inset-0 hover:text-brand-600 focus-visible:outline-none">{{ $room->name }}</a>
        </{{ $heading }}>

        <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-stone-600">
            <li>{{ trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]) }}</li>
            <li>{{ __('site.rooms.bed.'.$room->bed_type->value) }}</li>
            @if ($room->includes_breakfast)
                <li>{{ __('site.rooms.breakfast') }}</li>
            @endif
            @if ($room->has_wifi)
                <li>{{ __('site.rooms.wifi') }}</li>
            @endif
        </ul>

        <div class="mt-auto pt-5">
            @if ($discounted)
                <p class="text-sm text-stone-500">
                    <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                    <s>{{ Money::rupiah($room->base_price) }}</s>
                </p>
            @endif
            <p class="font-display text-xl font-bold text-stone-800">
                {{ Money::rupiah($room->nightly_price) }}
                <span class="font-sans text-xs font-normal text-stone-500">{{ __('site.rooms.per_night') }}</span>
            </p>
        </div>
    </div>
</article>
