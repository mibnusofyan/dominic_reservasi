@props(['result', 'url', 'hotelName' => null, 'heading' => 'h2'])

@php
    use App\Domain\Inventory\AvailabilityStatus;
    use App\Support\Money;

    $room = $result->room;
    $stay = $result->stay;
    $image = $room->imageUrl('images', 'thumb');
    $subtotal = $result->roomSubtotal();

    // Rincian dalam baris pendek yang dipotong bila terlalu panjang, seperti baris keterangan kartu Airbnb.
    $lines = array_filter([
        [trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]), __('site.rooms.bed.'.$room->bed_type->value)],
        $room->includes_breakfast ? [__('site.rooms.breakfast')] : [],
    ]);
@endphp

{{--
    Kartu hasil pencarian, seperti kartu listing Airbnb. Kamar yang tidak tersedia fotonya dipudarkan. Seluruh kartu
    bisa diklik lewat satu tautan di judul (pola "stretched link").
--}}
<article class="group relative flex h-full flex-col">
    <div class="relative overflow-hidden rounded-photo bg-mist">
        @if ($image)
            <img src="{{ $image }}" alt="" loading="lazy" @class(['aspect-[20/19] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]', 'opacity-50 grayscale' => ! $result->isAvailable()])>
        @else
            <div class="flex aspect-[20/19] w-full items-center justify-center bg-soft text-subtle" aria-hidden="true">
                <x-site.icon name="bed" class="size-10" :stroke="1.25" />
            </div>
        @endif
        @unless ($result->isAvailable())
            <span class="badge-photo absolute top-3 left-3">{{ __('site.search.unavailable') }}</span>
        @endunless
    </div>

    <div class="mt-3 flex flex-1 flex-col">
        @if ($hotelName)
            <p class="mb-0.5 text-xs leading-4 font-semibold text-brand-600">{{ $hotelName }}</p>
        @endif
        <{{ $heading }} class="text-[0.9375rem] leading-5 font-semibold text-ink">
            <a href="{{ $url }}" class="after:absolute after:inset-0 after:z-10 after:rounded-photo focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">{{ $room->name }}</a>
        </{{ $heading }}>

        <div class="mt-1 text-sm leading-5 text-muted">
            @foreach ($lines as $line)
                <p class="truncate">
                    @foreach ($line as $item)
                        @unless ($loop->first)<span aria-hidden="true"> · </span>@endunless{{ $item }}
                    @endforeach
                </p>
            @endforeach
        </div>

        <div class="mt-auto pt-2">
            @switch ($result->status)
                @case (AvailabilityStatus::Available)
                    <p class="text-[0.9375rem] leading-5 text-ink">
                        @if ($subtotal < $result->normalSubtotal())
                            <span class="mr-1 text-muted">
                                <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                                <s>{{ Money::rupiah($result->normalSubtotal()) }}</s>
                            </span>
                        @endif
                        <span class="font-semibold">{{ Money::rupiah((int) $subtotal) }}</span>
                    </p>
                    <p class="mt-0.5 text-sm text-muted underline decoration-line underline-offset-2">
                        {{ __('site.search.total_for', [
                            'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
                            'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
                        ]) }}
                    </p>
                    @break
                @case (AvailabilityStatus::TooSmall)
                    <p class="text-sm leading-relaxed text-ink-soft">
                        {{ __('site.search.status.too_small', [
                            'capacity' => trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]),
                            'guests' => trans_choice('site.rooms.guests', $stay->guests, ['count' => $stay->guests]),
                            'rooms' => $result->minimumRooms(),
                        ]) }}
                    </p>
                    @break
                @default
                    <p class="text-sm font-semibold text-muted">{{ __('site.search.status.'.$result->status->value) }}</p>
            @endswitch
        </div>
    </div>
</article>
