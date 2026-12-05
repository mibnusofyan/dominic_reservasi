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

    {{-- Hero: slider foto membulat dengan bilah cari berbentuk pil yang menumpang di tepi bawahnya. --}}
    <section class="container-page pt-3 sm:pt-6" aria-roledescription="carousel" aria-label="{{ __('site.home.slider') }}" data-slider>
        <div class="relative isolate h-[60vh] min-h-[26rem] overflow-hidden rounded-hero bg-ink sm:h-[66vh] lg:max-h-[40rem]">
            @foreach ($slides as $index => $slide)
                <div data-slide @class(['absolute inset-0 transition-opacity duration-700 ease-standard', 'opacity-0' => $index > 0])
                     role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ $slides->count() }}"
                     @if ($index > 0) aria-hidden="true" @endif>
                    @if ($slide['image'])
                        <img src="{{ $slide['image'] }}" alt="" class="size-full object-cover"
                             @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                        <div class="absolute inset-0 bg-linear-to-t from-black/70 via-black/20 to-black/5"></div>
                    @else
                        <div class="absolute inset-0 bg-linear-to-br from-brand-900 via-brand-600 to-brand-400"></div>
                    @endif

                    @if ($slide['title'] || $slide['description'])
                        <div class="absolute inset-x-0 bottom-24 px-6 text-white sm:bottom-28 sm:px-12 lg:bottom-20 lg:px-16">
                            <div class="max-w-3xl">
                                @if ($slide['title'])
                                    <p class="text-[2rem] leading-[1.05] font-extrabold tracking-[-0.03em] text-balance drop-shadow-sm sm:text-5xl">{{ $slide['title'] }}</p>
                                @endif
                                @if ($slide['description'])
                                    <p class="mt-3 max-w-xl text-base leading-relaxed text-white/90 sm:text-lg">{{ $slide['description'] }}</p>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach

            <h1 class="sr-only">{{ $hotel->name }}</h1>

            @if ($slides->count() > 1)
                <div class="absolute top-4 right-4 z-10 flex items-center gap-3 sm:top-auto sm:right-12 sm:bottom-28 lg:right-16 lg:bottom-20">
                    <div class="hidden items-center gap-1.5 rounded-full bg-black/30 px-3 py-2 backdrop-blur-sm sm:flex" data-slider-dots hidden>
                        @foreach ($slides as $index => $slide)
                            <button type="button" data-slider-dot aria-current="{{ $index === 0 ? 'true' : 'false' }}"
                                    aria-label="{{ __('site.home.slider_go', ['number' => $index + 1]) }}"
                                    class="h-1.5 w-1.5 cursor-pointer rounded-full bg-white/55 transition-all duration-300 ease-standard hover:bg-white aria-[current=true]:w-4 aria-[current=true]:bg-white"></button>
                        @endforeach
                    </div>
                    <button type="button" data-slider-prev aria-label="{{ __('site.home.slider_prev') }}" class="btn-icon-light size-10">
                        <x-site.icon name="chevron-left" class="size-4" :stroke="2.5" />
                    </button>
                    <button type="button" data-slider-next aria-label="{{ __('site.home.slider_next') }}" class="btn-icon-light size-10">
                        <x-site.icon name="chevron-right" class="size-4" :stroke="2.5" />
                    </button>
                </div>
            @endif
        </div>

        <div class="relative z-10 mx-auto -mt-14 max-w-[58rem] px-2 sm:-mt-12 sm:px-6 lg:-mt-[2.0625rem]">
            <x-site.search-form />
        </div>
    </section>

    @if ($galleryItems->isNotEmpty())
        <x-site.section :title="$sectionTitle('gallery')">
            <x-slot:action>
                <a href="{{ route('facilities.index') }}" class="link inline-flex items-center gap-1.5 text-sm">
                    {{ __('site.home.view_facilities') }}
                    <x-site.icon name="chevron-right" class="size-4" :stroke="2" />
                </a>
            </x-slot:action>

            <x-site.photo-grid :photos="$galleryItems" group="home-gallery" />
        </x-site.section>
    @endif

    @if ($favoriteRooms->isNotEmpty())
        <x-site.section :title="$sectionTitle('favorite')" class="border-t border-line-soft">
            <x-slot:action>
                <a href="{{ route('rooms.index') }}" class="link inline-flex items-center gap-1.5 text-sm">
                    {{ __('site.home.view_rooms') }}
                    <x-site.icon name="chevron-right" class="size-4" :stroke="2" />
                </a>
            </x-slot:action>

            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($favoriteRooms as $room)
                    <li><x-site.room-card :room="$room" /></li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($facilities->isNotEmpty())
        <x-site.section :title="$sectionTitle('awesome')" class="border-t border-line-soft">
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($facilities as $facility)
                    <li>
                        <x-site.content-card :title="$facility->name" :image="$facility->imageUrl('image', 'thumb')" heading="h3"
                                             :text="$facility->description ? PlainText::excerpt($facility->description, 110) : null" />
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($events->isNotEmpty())
        <x-site.section :title="$sectionTitle('news')" class="border-t border-line-soft">
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($events as $event)
                    <li class="group relative">
                        <div class="overflow-hidden rounded-photo bg-mist">
                            @if ($image = $event->imageUrl('image', 'thumb'))
                                <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
                            @else
                                <div class="flex aspect-[4/3] w-full items-center justify-center bg-soft text-subtle" aria-hidden="true">
                                    <x-site.icon name="calendar" class="size-9" :stroke="1.25" />
                                </div>
                            @endif
                        </div>
                        <h3 class="mt-3 text-base leading-snug font-semibold text-ink">
                            <a href="{{ route('events.show', $event->urlKey()) }}" class="after:absolute after:inset-0 after:rounded-photo focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">{{ $event->title }}</a>
                        </h3>
                        <x-site.event-date :event="$event" class="mt-1" />
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    {{-- Ulasan yang sudah ditampilkan staf (A-02), dengan nama depan dan inisial tamu saja. Komentar adalah teks biasa. --}}
    @if ($reviews->isNotEmpty())
        <x-site.section :title="$sectionTitle('review')" id="ulasan" class="border-t border-line-soft">
            <ul class="grid gap-x-16 gap-y-10 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($reviews as $review)
                    @php($name = $review->member->publicName())
                    {{-- Seperti kutipan ulasan: bintang dan komentar dulu, lalu tamunya (urutan ini juga dikunci test). --}}
                    <li class="flex flex-col">
                        <p class="flex items-center gap-0.5 text-ink" role="img" aria-label="{{ __('site.home.review.rating', ['rating' => $review->rating]) }}">
                            @for ($star = 1; $star <= 5; $star++)
                                <x-site.icon name="star" :class="$star > $review->rating ? 'size-3.5 text-line' : 'size-3.5'" />
                            @endfor
                        </p>
                        @if ($review->comment !== null)
                            <p class="mt-3 leading-relaxed whitespace-pre-line text-ink-soft">{{ Str::limit($review->comment, HomeController::REVIEW_EXCERPT) }}</p>
                        @endif
                        <div class="mt-5 flex items-center gap-3">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-ink text-base font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                            <div>
                                <p class="font-semibold text-ink">{{ $name }}</p>
                                <p class="text-sm text-muted">{{ __('site.home.review.stay', ['month' => $review->booking->check_in_date->translatedFormat('F Y')]) }}</p>
                            </div>
                        </div>
                        @if ($review->reply !== null)
                            <div class="mt-4 rounded-card bg-soft p-4 text-sm">
                                <p class="font-semibold text-ink">{{ __('site.home.review.reply', ['hotel' => $hotel->name]) }}</p>
                                <p class="mt-1 leading-relaxed whitespace-pre-line text-muted">{{ Str::limit($review->reply, HomeController::REVIEW_EXCERPT) }}</p>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($content?->translated('overview_title') || $content?->translated('overview_description'))
        <section class="container-page pt-4 pb-16 sm:pb-20">
            <div class="relative isolate overflow-hidden rounded-hero bg-brand-950 text-white">
                <div class="absolute inset-0 -z-10 bg-linear-to-br from-brand-700 via-brand-800 to-brand-950"></div>
                <div class="grid items-center gap-10 p-8 sm:p-12 lg:grid-cols-2 lg:gap-16 lg:p-16">
                    <div @class(['lg:col-span-2 lg:max-w-3xl' => $overviewImages === []])>
                        @if ($content->translated('overview_title'))
                            <h2 class="text-[1.75rem] leading-tight font-bold tracking-[-0.02em] text-balance sm:text-4xl">{{ $content->translated('overview_title') }}</h2>
                        @endif
                        @if ($content->translated('overview_description'))
                            <p class="mt-5 text-base leading-relaxed whitespace-pre-line text-white/85 sm:text-lg">{{ PlainText::fromHtml($content->translated('overview_description')) }}</p>
                        @endif
                        <a href="{{ route('rooms.index') }}" class="btn-light mt-8">
                            {{ __('site.home.view_rooms') }}
                            <x-site.icon name="arrow-right" class="size-4" :stroke="2" />
                        </a>
                    </div>

                    @if ($overviewImages !== [])
                        <div class="grid grid-cols-2 gap-4">
                            @foreach (array_slice($overviewImages, 0, 2) as $image)
                                <img src="{{ $image }}" alt="" loading="lazy" @class(['aspect-[3/4] w-full rounded-photo object-cover shadow-card', 'mt-10' => $loop->even])>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif
</x-layouts.site>
