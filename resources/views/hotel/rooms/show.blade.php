@php
    use App\Support\Money;
    use App\Support\PlainText;

    $photos = $room->imageSet('images');
    $description = PlainText::fromHtml($room->description);
    $discounted = $room->nightly_price < $room->base_price;

    $features = [
        __('site.rooms.feature.type') => $room->roomType->name,
        __('site.rooms.feature.capacity') => trans_choice('site.rooms.guests', $room->capacity, ['count' => $room->capacity]),
        __('site.rooms.feature.bed') => __('site.rooms.bed.'.$room->bed_type->value),
        __('site.rooms.feature.breakfast') => __($room->includes_breakfast ? 'site.rooms.value.included' : 'site.rooms.value.not_included'),
        __('site.rooms.feature.wifi') => __($room->has_wifi ? 'site.rooms.value.available' : 'site.rooms.value.not_available'),
        __('site.rooms.feature.smoking') => __($room->is_smoking ? 'site.rooms.value.smoking' : 'site.rooms.value.non_smoking'),
        __('site.rooms.feature.extrabed') => __($room->allows_extrabed ? 'site.rooms.value.extrabed' : 'site.rooms.value.not_available'),
    ];
@endphp

<x-layouts.site :title="$room->name" :image="\App\Support\StructuredData::absolute($photos[0]['large'] ?? null)"
                :description="__('site.rooms.meta', ['room' => $room->name, 'hotel' => $hotel->name, 'price' => Money::rupiah($room->nightly_price)])">
    <x-site.page-header :title="$room->name" :breadcrumbs="[__('site.rooms.title') => route('rooms.index'), $room->name => null]">
        <p class="mt-1 text-sm text-stone-600">{{ $room->roomType->name }}</p>
    </x-site.page-header>

    <div class="mx-auto grid max-w-6xl gap-10 px-4 py-10 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($photos !== [])
                <a href="{{ $photos[0]['large'] }}" data-lightbox="room" data-caption="{{ $room->name }}"
                   class="block overflow-hidden rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                    <img src="{{ $photos[0]['large'] }}" alt="{{ __('site.rooms.photo', ['room' => $room->name, 'number' => 1]) }}"
                         fetchpriority="high" class="aspect-[16/10] w-full object-cover">
                </a>

                @if (count($photos) > 1)
                    <ul class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4">
                        @foreach (array_slice($photos, 1) as $index => $photo)
                            <li>
                                <a href="{{ $photo['large'] }}" data-lightbox="room" data-caption="{{ $room->name }}"
                                   class="block overflow-hidden rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                    <img src="{{ $photo['thumb'] }}" alt="{{ __('site.rooms.photo', ['room' => $room->name, 'number' => $index + 2]) }}"
                                         loading="lazy" class="aspect-[4/3] w-full object-cover">
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @else
                <div class="aspect-[16/10] w-full rounded-sm bg-stone-200" aria-hidden="true"></div>
            @endif

            <h2 class="mt-10 font-display text-xl font-bold text-stone-800">{{ __('site.rooms.features') }}</h2>
            <dl class="mt-4 grid gap-x-10 sm:grid-cols-2">
                @foreach ($features as $label => $value)
                    <div class="flex justify-between gap-4 border-b border-stone-200 py-3 text-sm">
                        <dt class="text-stone-500">{{ $label }}</dt>
                        <dd class="text-right font-bold text-stone-800">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($description !== '')
                <h2 class="mt-10 font-display text-xl font-bold text-stone-800">{{ __('site.rooms.about') }}</h2>
                <p class="mt-4 leading-relaxed whitespace-pre-line text-stone-700">{{ $description }}</p>
            @endif
        </div>

        <aside class="lg:col-span-1">
            <div class="rounded-sm border border-stone-200 bg-white p-6 shadow-sm lg:sticky lg:top-24">
                @if ($availability === null)
                    @if ($discounted)
                        <p class="text-sm text-stone-500">
                            <span class="sr-only">{{ __('site.rooms.normal_price') }}</span>
                            <s>{{ Money::rupiah($room->base_price) }}</s>
                        </p>
                    @endif
                    <p class="font-display text-3xl font-bold text-stone-800">{{ Money::rupiah($room->nightly_price) }}</p>
                    <p class="text-sm text-stone-500">{{ __('site.rooms.per_night') }}</p>

                    <p class="mt-4 text-sm text-stone-600">{{ __('site.rooms.price_for_night', ['date' => $checkIn->translatedFormat('j F Y')]) }}</p>
                @else
                    <x-site.stay-price :result="$availability" />
                @endif

                <h2 class="sr-only">{{ __('site.search.check') }}</h2>
                <x-site.search-form :action="route('rooms.show', $room->urlKey())" :stay="$stay" :check-in="$checkIn"
                                    :stacked="true" prefix="room" :submit="__('site.search.check')" class="mt-6 border-t border-stone-200 pt-5" />

                <p class="mt-4 text-xs leading-relaxed text-stone-500">{{ __($availability === null ? 'site.rooms.availability_note' : 'site.search.recheck') }}</p>
            </div>
        </aside>
    </div>

    @if ($otherRooms->isNotEmpty())
        <x-site.section :title="__('site.rooms.other_rooms')" tone="grey">
            <ul class="grid gap-6 md:grid-cols-3">
                @foreach ($otherRooms as $other)
                    <li><x-site.room-card :room="$other" :check-in="$checkIn" :stay="$stay" /></li>
                @endforeach
            </ul>
        </x-site.section>
    @endif
</x-layouts.site>
