@props(['room', 'heading' => 'h3', 'checkIn' => null, 'stay' => null])

@php
    use App\Support\CheckInDate;
    use App\Support\Money;
    use App\Support\StaySearch;

    $image = $room->imageUrl('images', 'thumb');
    // Malam tanpa harga tidak bisa dipesan: harga bawaan tampil sebagai harga normal, bukan harga malam itu.
    $priced = (bool) $room->night_priced;
    $night = $checkIn ?? today();
    $discounted = $priced && $room->nightly_price < $room->base_price;
    $saving = $discounted && $room->base_price > 0 ? (int) round((1 - $room->nightly_price / $room->base_price) * 100) : 0;
    // Pencarian yang sedang dibuka ikut dibawa ke detail kamar.
    $url = $stay !== null
        ? route('rooms.show', ['room' => $room->urlKey()] + StaySearch::query($stay))
        : route('rooms.show', array_filter([
            'room' => $room->urlKey(),
            'check_in' => $checkIn ? CheckInDate::queryValue($checkIn) : null,
        ]));

    // Rincian dalam dua baris pendek yang dipotong bila terlalu panjang, seperti baris keterangan kartu Airbnb.
    $lines = array_filter([
        [trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]), __('site.rooms.bed.'.$room->bed_type->value)],
        array_values(array_filter([
            $room->includes_breakfast ? __('site.rooms.breakfast') : null,
            $room->has_wifi ? __('site.rooms.wifi') : null,
        ])),
    ]);
@endphp

{{--
    Kartu kamar seperti kartu listing Airbnb: foto membulat yang sedikit membesar saat disentuh, nama, rincian, dan
    harga per malam. Seluruh kartu bisa diklik lewat satu tautan di judul (pola "stretched link").
--}}
<article class="group relative flex h-full flex-col">
    <div class="relative overflow-hidden rounded-photo bg-mist">
        @if ($image)
            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[20/19] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
        @else
            <div class="flex aspect-[20/19] w-full items-center justify-center bg-soft text-subtle" aria-hidden="true">
                <x-site.icon name="bed" class="size-10" :stroke="1.25" />
            </div>
        @endif

        @if ($saving > 0)
            <span class="badge-photo absolute top-3 left-3">{{ __('site.rooms.save', ['percent' => $saving]) }}</span>
        @endif
    </div>

    <div class="mt-3 flex flex-1 flex-col">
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

        <p class="mt-auto pt-2 text-[0.9375rem] leading-5 text-ink">
            @if ($discounted)
                <span class="mr-1 text-muted">
                    <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                    <s>{{ Money::rupiah($room->base_price) }}</s>
                </span>
            @elseif (! $priced)
                <span class="text-muted">{{ __('site.rooms.normal_price') }}</span>
            @endif
            <span class="font-semibold">{{ Money::rupiah($room->nightly_price) }}</span>
            <span class="text-muted">{{ __('site.rooms.per_night') }}</span>
        </p>
        @unless ($priced)
            <p class="mt-0.5 text-sm leading-5 text-muted">{{ __('site.rooms.not_bookable', ['date' => $night->translatedFormat('j M')]) }}</p>
        @endunless
    </div>
</article>
