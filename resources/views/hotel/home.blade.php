@php
    // Judul bagian bisa diatur hotel per bahasa; bila kosong, judul bawaan dipakai.
    $sectionTitle = static function (string $key) use ($content): string {
        $titles = $content?->section_titles[$key] ?? [];

        return $titles[app()->getLocale()] ?? __('site.home.sections.'.$key);
    };

    $slides = $sliders->filter(fn ($slider) => $slider->imageUrl('image') !== null)->values();
    $overviewImages = $content?->imageUrls('overview', 'thumb') ?? [];
@endphp

<x-layouts.site :description="str($content?->translated('overview_description'))->limit(155)->toString() ?: null">
    {{-- Slider beranda dengan formulir cari di bawahnya --}}
    <section class="relative bg-stone-900" aria-roledescription="carousel" aria-label="{{ __('site.home.slider') }}" data-slider>
        <div class="relative h-[55vh] min-h-80 overflow-hidden sm:h-[70vh]">
            @forelse ($slides as $index => $slide)
                <div data-slide @class(['absolute inset-0 transition-opacity duration-700', 'opacity-0' => $index > 0])
                     role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ $slides->count() }}"
                     @if ($index > 0) aria-hidden="true" @endif>
                    <img src="{{ $slide->imageUrl('image') }}" alt="" class="size-full object-cover"
                         @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-black/30"></div>

                    @if ($slide->translated('title') || $slide->translated('description'))
                        <div class="absolute inset-x-0 bottom-24 px-4 text-center text-white sm:bottom-32">
                            @if ($slide->translated('title'))
                                <p class="font-display text-3xl font-bold tracking-wide uppercase drop-shadow sm:text-5xl">{{ $slide->translated('title') }}</p>
                            @endif
                            @if ($slide->translated('description'))
                                <p class="mx-auto mt-3 max-w-2xl text-base drop-shadow sm:text-lg">{{ $slide->translated('description') }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="absolute inset-0 bg-gradient-to-br from-brand-700 to-brand-500"></div>
            @endforelse

            <h1 class="sr-only">{{ $hotel->name }}</h1>

            @if ($slides->count() > 1)
                <div class="absolute inset-x-0 top-1/2 flex -translate-y-1/2 justify-between px-3">
                    <button type="button" data-slider-prev aria-label="{{ __('site.home.slider_prev') }}"
                            class="flex size-11 items-center justify-center rounded-full bg-black/40 text-white hover:bg-black/60 focus-visible:outline-2 focus-visible:outline-white">
                        <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
                    </button>
                    <button type="button" data-slider-next aria-label="{{ __('site.home.slider_next') }}"
                            class="flex size-11 items-center justify-center rounded-full bg-black/40 text-white hover:bg-black/60 focus-visible:outline-2 focus-visible:outline-white">
                        <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 4.5 13 10l-5.5 5.5"/></svg>
                    </button>
                </div>
            @endif
        </div>

        <div class="relative z-10 mx-auto -mt-16 max-w-6xl px-4 pb-8">
            <x-site.search-form />
        </div>
    </section>

    @if ($galleryItems->isNotEmpty())
        <x-site.section :title="$sectionTitle('gallery')">
            <ul class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ($galleryItems as $item)
                    <li>
                        @if ($image = $item->imageUrl('image', 'thumb'))
                            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full rounded-sm object-cover">
                        @else
                            <div class="aspect-[4/3] w-full rounded-sm bg-stone-200" aria-hidden="true"></div>
                        @endif
                        <p class="mt-2 text-sm text-stone-700">{{ $item->title }}</p>
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($favoriteRooms->isNotEmpty())
        <x-site.section :title="$sectionTitle('favorite')" tone="grey">
            <ul class="grid gap-6 md:grid-cols-3">
                @foreach ($favoriteRooms as $room)
                    <li><x-site.room-card :room="$room" /></li>
                @endforeach
            </ul>

            <p class="mt-10 text-center">
                <a href="{{ route('rooms.index') }}" class="btn-accent">{{ __('site.home.view_rooms') }}</a>
            </p>
        </x-site.section>
    @endif

    @if ($facilities->isNotEmpty())
        <x-site.section :title="$sectionTitle('awesome')">
            <ul class="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($facilities as $facility)
                    <li class="text-center">
                        @if ($image = $facility->imageUrl('image', 'thumb'))
                            <img src="{{ $image }}" alt="" loading="lazy" class="mx-auto aspect-square w-40 rounded-full object-cover">
                        @endif
                        <h3 class="mt-4 font-display text-base font-bold tracking-wide text-stone-800 uppercase">{{ $facility->name }}</h3>
                        @if ($facility->description)
                            <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ str(strip_tags($facility->description))->limit(110) }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($events->isNotEmpty())
        <x-site.section :title="$sectionTitle('news')" tone="grey">
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($events as $event)
                    <li class="overflow-hidden rounded-sm border border-stone-200 bg-white">
                        @if ($image = $event->imageUrl('image', 'thumb'))
                            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
                        @endif
                        <div class="p-4">
                            <h3 class="font-display font-bold text-stone-800">{{ $event->title }}</h3>
                            @if ($event->starts_on)
                                <p class="mt-1 text-sm text-stone-500">{{ $event->starts_on->translatedFormat('j F Y') }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($content?->translated('overview_title') || $content?->translated('overview_description'))
        <section class="bg-brand-500 py-16 text-white">
            <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 md:grid-cols-2">
                @if ($overviewImages !== [])
                    <div class="flex justify-center gap-4">
                        @foreach (array_slice($overviewImages, 0, 2) as $image)
                            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-square w-36 rounded-full border-4 border-accent-400 object-cover sm:w-44">
                        @endforeach
                    </div>
                @endif

                <div @class(['md:col-span-2' => $overviewImages === []])>
                    @if ($content->translated('overview_title'))
                        <h2 class="font-display text-2xl font-bold tracking-wide text-accent-400 uppercase">{{ $content->translated('overview_title') }}</h2>
                    @endif
                    @if ($content->translated('overview_description'))
                        <p class="mt-4 leading-relaxed text-white/90">{{ strip_tags($content->translated('overview_description')) }}</p>
                    @endif
                </div>
            </div>
        </section>
    @endif
</x-layouts.site>
