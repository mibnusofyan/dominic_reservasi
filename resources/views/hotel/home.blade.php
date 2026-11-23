@php
    use App\Http\Controllers\HomeController;
    use App\Support\PlainText;
    use Illuminate\Support\Str;

    // Judul bagian bisa diatur hotel per bahasa; bila kosong, judul bawaan dipakai.
    $sectionTitle = static function (string $key) use ($content): string {
        $titles = $content?->section_titles[$key] ?? [];

        return $titles[app()->getLocale()] ?? __('site.home.sections.'.$key);
    };

    // Slider tanpa gambar memakai foto hotel dari situs grup, supaya judulnya tetap tampil; bila foto itu juga
    // tidak ada, latar warna merek yang dipakai. Hotel yang belum punya slider menampilkan namanya.
    $heroFallback = $hotel->imageUrl('landing');
    $slides = $sliders->map(fn ($slider) => [
        'image' => $slider->imageUrl('image') ?? $heroFallback,
        'title' => $slider->translated('title'),
        'description' => $slider->translated('description'),
    ])->values();

    if ($slides->isEmpty()) {
        $slides->push(['image' => $heroFallback, 'title' => $hotel->name, 'description' => null]);
    }

    $overviewImages = $content?->imageUrls('overview', 'thumb') ?? [];
    $metaDescription = PlainText::excerpt($content?->translated('overview_description'), 155) ?: null;
    $heroImage = \App\Support\StructuredData::absolute($slides->first()['image']);
@endphp

<x-layouts.site :description="$metaDescription">
    <x-site.json-ld :data="\App\Support\StructuredData::hotel($hotel, $metaDescription, $heroImage)" />

    {{-- Slider beranda dengan formulir cari di bawahnya --}}
    <section class="relative bg-stone-900" aria-roledescription="carousel" aria-label="{{ __('site.home.slider') }}" data-slider>
        <div class="relative h-[55vh] min-h-80 overflow-hidden sm:h-[70vh]">
            @foreach ($slides as $index => $slide)
                <div data-slide @class(['absolute inset-0 transition-opacity duration-700', 'opacity-0' => $index > 0])
                     role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ $slides->count() }}"
                     @if ($index > 0) aria-hidden="true" @endif>
                    @if ($slide['image'])
                        <img src="{{ $slide['image'] }}" alt="" class="size-full object-cover"
                             @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-black/30"></div>
                    @else
                        <div class="absolute inset-0 bg-gradient-to-br from-brand-700 to-brand-500"></div>
                    @endif

                    @if ($slide['title'] || $slide['description'])
                        <div class="absolute inset-x-0 bottom-24 px-4 text-center text-white sm:bottom-32">
                            @if ($slide['title'])
                                <p class="font-display text-3xl font-bold tracking-wide uppercase drop-shadow sm:text-5xl">{{ $slide['title'] }}</p>
                            @endif
                            @if ($slide['description'])
                                <p class="mx-auto mt-3 max-w-2xl text-base drop-shadow sm:text-lg">{{ $slide['description'] }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach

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
            <x-site.photo-grid :photos="$galleryItems" group="home-gallery" />

            <p class="mt-10 text-center">
                <a href="{{ route('facilities.index') }}" class="btn-accent">{{ __('site.home.view_facilities') }}</a>
            </p>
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
                            <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ PlainText::excerpt($facility->description, 110) }}</p>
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
                    <li class="relative overflow-hidden rounded-sm border border-stone-200 bg-white focus-within:ring-2 focus-within:ring-brand-700">
                        @if ($image = $event->imageUrl('image', 'thumb'))
                            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
                        @endif
                        <div class="p-4">
                            <h3 class="font-display font-bold text-stone-800">
                                <a href="{{ route('events.show', $event->urlKey()) }}" class="after:absolute after:inset-0 hover:text-brand-600 focus-visible:outline-none">{{ $event->title }}</a>
                            </h3>
                            <x-site.event-date :event="$event" class="mt-1" />
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    {{-- Ulasan yang sudah ditampilkan staf (A-02), dengan nama depan dan inisial tamu saja. Komentar adalah teks biasa. --}}
    @if ($reviews->isNotEmpty())
        <x-site.section :title="$sectionTitle('review')" id="ulasan">
            <ul class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($reviews as $review)
                    <li class="flex flex-col rounded-sm border border-stone-200 bg-white p-5">
                        <p class="text-lg leading-none text-accent-500" role="img" aria-label="{{ __('site.home.review.rating', ['rating' => $review->rating]) }}">
                            {{ str_repeat('★', $review->rating) }}<span class="text-stone-300">{{ str_repeat('★', 5 - $review->rating) }}</span>
                        </p>
                        @if ($review->comment !== null)
                            <p class="mt-3 leading-relaxed whitespace-pre-line text-stone-700">{{ Str::limit($review->comment, HomeController::REVIEW_EXCERPT) }}</p>
                        @endif
                        <p class="mt-4 text-sm font-bold text-stone-800">{{ $review->member->publicName() }}</p>
                        <p class="text-xs text-stone-500">{{ __('site.home.review.stay', ['month' => $review->booking->check_in_date->translatedFormat('F Y')]) }}</p>
                        @if ($review->reply !== null)
                            <div class="mt-4 border-l-2 border-brand-500 pl-3 text-sm">
                                <p class="font-bold text-stone-800">{{ __('site.home.review.reply', ['hotel' => $hotel->name]) }}</p>
                                <p class="mt-1 whitespace-pre-line text-stone-600">{{ Str::limit($review->reply, HomeController::REVIEW_EXCERPT) }}</p>
                            </div>
                        @endif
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
                        <p class="mt-4 leading-relaxed whitespace-pre-line text-white/90">{{ PlainText::fromHtml($content->translated('overview_description')) }}</p>
                    @endif
                </div>
            </div>
        </section>
    @endif
</x-layouts.site>
