@php
    use App\Domain\Inventory\AvailabilityStatus;
    use App\Support\Money;
    use App\Support\PlainText;
    use App\Support\StaySearch;

    $photos = $room->imageSet('images');
    $description = PlainText::fromHtml($room->description);
    // Malam tanpa harga tidak bisa dipesan: harga bawaan tampil sebagai harga normal, bukan harga malam itu.
    $priced = (bool) $room->night_priced;
    $discounted = $priced && $room->nightly_price < $room->base_price;
    $capacity = trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]);

    // Rincian kamar sebagai daftar ikon, seperti "Apa yang ditawarkan tempat ini" di Airbnb.
    $features = [
        ['door', __('site.rooms.feature.type'), $room->roomType->name],
        ['users', __('site.rooms.feature.capacity'), $capacity],
        ['bed', __('site.rooms.feature.bed'), __('site.rooms.bed.'.$room->bed_type->value)],
        ['coffee', __('site.rooms.feature.breakfast'), __($room->includes_breakfast ? 'site.rooms.value.included' : 'site.rooms.value.not_included')],
        ['wifi', __('site.rooms.feature.wifi'), __($room->has_wifi ? 'site.rooms.value.available' : 'site.rooms.value.not_available')],
        ['ban', __('site.rooms.feature.smoking'), __($room->is_smoking ? 'site.rooms.value.smoking' : 'site.rooms.value.non_smoking')],
        ['plus', __('site.rooms.feature.extrabed'), __($room->allows_extrabed ? 'site.rooms.value.extrabed' : 'site.rooms.value.not_available')],
    ];

    // Mosaik foto seperti halaman listing Airbnb: satu foto besar dan sampai empat foto kecil.
    $mosaic = array_slice($photos, 0, 5);
    $mosaicCount = count($mosaic);
    // Di layar kecil hanya foto pertama yang tampil, selebar mosaik.
    $tileClass = static fn (int $index): string => match (true) {
        $index === 0 && $mosaicCount === 1 => 'col-span-4 row-span-2',
        $index === 0 => 'col-span-4 row-span-2 md:col-span-2',
        $mosaicCount === 2 => 'col-span-2 row-span-2 hidden md:block',
        $mosaicCount === 3 || ($mosaicCount === 4 && $index === 1) => 'col-span-2 hidden md:block',
        default => 'hidden md:block',
    };
    $available = $availability?->isAvailable() ?? false;
@endphp

<x-layouts.site :title="$room->name" :image="\App\Support\StructuredData::absolute($photos[0]['large'] ?? null)" :bottom-bar="true"
                :description="__('site.rooms.meta', ['room' => $room->name, 'hotel' => $hotel->name, 'price' => Money::rupiah($room->nightly_price)])">
    <x-site.page-header :title="$room->name" :breadcrumbs="[__('site.rooms.title') => route('rooms.index'), $room->name => null]" class="container-narrow">
        <p class="mt-1.5 text-base text-muted">{{ $room->roomType->name }} · {{ $hotel->name }}</p>
    </x-site.page-header>

    <div class="container-narrow pt-6">
        @if ($photos !== [])
            <div class="relative">
                <div class="grid h-[19rem] grid-cols-4 grid-rows-2 gap-2 overflow-hidden rounded-card sm:h-[26rem] lg:h-[29rem]">
                    @foreach ($mosaic as $index => $photo)
                        <a href="{{ $photo['large'] }}" data-lightbox="room" data-caption="{{ $room->name }}"
                           @class(['group relative block overflow-hidden bg-mist focus-visible:outline-offset-[-4px] focus-visible:outline-white', $tileClass($index)])>
                            <img src="{{ $index === 0 ? $photo['large'] : $photo['thumb'] }}" alt="{{ __('site.rooms.photo', ['room' => $room->name, 'number' => $index + 1]) }}"
                                 @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif
                                 class="size-full object-cover transition duration-300 ease-standard group-hover:brightness-90">
                        </a>
                    @endforeach
                </div>

                {{-- Foto selebihnya tetap masuk penampil foto, tanpa tampil di mosaik. --}}
                @foreach (array_slice($photos, 5) as $index => $photo)
                    <a href="{{ $photo['large'] }}" data-lightbox="room" data-caption="{{ $room->name }}" class="hidden">
                        <span class="sr-only">{{ __('site.rooms.photo', ['room' => $room->name, 'number' => $index + 6]) }}</span>
                    </a>
                @endforeach

                @if (count($photos) > 1)
                    <a href="{{ $photos[0]['large'] }}" data-lightbox-open="room"
                       class="absolute right-4 bottom-4 inline-flex items-center gap-2 rounded-lg border border-ink bg-white px-4 py-2 text-sm font-semibold text-ink shadow-badge transition-colors hover:bg-soft">
                        <x-site.icon name="grid" class="size-4" />
                        {{ __('site.rooms.all_photos') }}
                    </a>
                @endif
            </div>
        @else
            <div class="flex h-[19rem] w-full items-center justify-center rounded-card bg-soft text-subtle sm:h-[26rem]" aria-hidden="true">
                <x-site.icon name="photo" class="size-14" :stroke="1" />
            </div>
        @endif
    </div>

    <div class="container-narrow grid gap-12 pt-8 pb-16 lg:grid-cols-[minmax(0,1fr)_23.5rem] lg:gap-20">
        <div>
            <div class="border-b border-line-soft pb-8">
                <h2 class="section-heading">{{ $room->roomType->name }}</h2>
                <p class="mt-1 text-base text-ink-soft">
                    {{ $capacity }} · {{ __('site.rooms.bed.'.$room->bed_type->value) }}
                    @if ($room->includes_breakfast) · {{ __('site.rooms.breakfast') }} @endif
                </p>
            </div>

            <div class="border-b border-line-soft py-8">
                <h2 class="section-heading">{{ __('site.rooms.features') }}</h2>
                <dl class="mt-6 grid gap-x-10 gap-y-5 sm:grid-cols-2">
                    @foreach ($features as [$icon, $label, $value])
                        <div class="flex items-start gap-4">
                            <x-site.icon :name="$icon" class="mt-0.5 size-6" :stroke="1.5" />
                            <div>
                                <dt class="text-sm text-muted">{{ $label }}</dt>
                                <dd class="text-base font-medium text-ink">{{ $value }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>

            @if ($description !== '')
                <div class="py-8">
                    <h2 class="section-heading">{{ __('site.rooms.about') }}</h2>
                    <p class="mt-4 text-base leading-relaxed whitespace-pre-line text-ink-soft">{{ $description }}</p>
                </div>
            @endif
        </div>

        <aside id="pesan" class="scroll-mt-28">
            <div class="card-elevated p-6 lg:sticky lg:top-28">
                @if ($availability === null)
                    <p class="flex flex-wrap items-baseline gap-x-2">
                        @if ($discounted)
                            <span class="text-base text-muted">
                                <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                                <s>{{ Money::rupiah($room->base_price) }}</s>
                            </span>
                        @elseif (! $priced)
                            <span class="text-base text-muted">{{ __('site.rooms.normal_price') }}</span>
                        @endif
                        <span class="text-[1.375rem] leading-tight font-bold tracking-[-0.01em] text-ink">{{ Money::rupiah($room->nightly_price) }}</span>
                        <span class="text-base text-muted">{{ __('site.rooms.per_night') }}</span>
                    </p>

                    <p class="mt-1 text-sm text-muted">{{ __($priced ? 'site.rooms.price_for_night' : 'site.rooms.not_bookable', ['date' => $checkIn->translatedFormat('j F Y')]) }}</p>
                @else
                    <x-site.stay-price :result="$availability" />
                @endif

                <h2 class="sr-only">{{ __('site.search.check') }}</h2>
                <x-site.search-form :action="route('rooms.show', $room->urlKey())" :stay="$stay" :check-in="$checkIn" :secondary="$available"
                                    :stacked="true" prefix="room" :submit="__('site.search.check')" :class="$availability !== null ? 'mt-6 border-t border-line pt-6' : 'mt-6'" />

                <p class="mt-4 text-center text-sm leading-relaxed text-muted">{{ __($availability === null ? 'site.rooms.availability_note' : 'site.search.recheck') }}</p>
            </div>
        </aside>
    </div>

    @if ($otherRooms->isNotEmpty())
        <x-site.section :title="__('site.rooms.other_rooms')" width="narrow" class="border-t border-line-soft">
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($otherRooms as $other)
                    <li><x-site.room-card :room="$other" :check-in="$checkIn" :stay="$stay" /></li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    {{-- Bilah pemesanan tetap di bawah layar kecil, seperti bilah "Reserve" Airbnb di ponsel. --}}
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white lg:hidden">
        <div class="container-narrow flex h-20 items-center justify-between gap-4">
            <p class="min-w-0">
                @if ($available)
                    <span class="block truncate text-base font-semibold text-ink">{{ Money::rupiah((int) $availability->roomSubtotal()) }}</span>
                    <span class="block truncate text-sm text-muted">{{ trans_choice('site.search.nights_count', $availability->stay->nights, ['count' => $availability->stay->nights]) }} · {{ trans_choice('site.search.rooms_count', $availability->stay->rooms, ['count' => $availability->stay->rooms]) }}</span>
                @else
                    <span class="block truncate text-base font-semibold text-ink">{{ Money::rupiah($room->nightly_price) }}</span>
                    <span class="block truncate text-sm text-muted">{{ __($priced ? 'site.rooms.per_night' : 'site.rooms.normal_per_night') }}</span>
                @endif
            </p>
            @if ($available)
                <a href="{{ route('checkout.create', ['room' => $room->id] + StaySearch::query($availability->stay)) }}" class="btn-brand">{{ __('site.checkout.book') }}</a>
            @else
                <a href="#pesan" class="btn-brand">{{ __('site.search.check') }}</a>
            @endif
        </div>
    </div>
</x-layouts.site>
