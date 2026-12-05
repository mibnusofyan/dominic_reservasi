<x-layouts.site>
    <x-site.json-ld :data="\App\Support\StructuredData::organization(config('app.name'), $siteHotels)" />

    {{-- Pencarian kamar di semua hotel (matriks fitur C-02): judul di tengah dan bilah cari pil, seperti beranda Airbnb. --}}
    <section class="relative isolate overflow-hidden border-b border-line-soft">
        <div class="absolute inset-0 -z-10 bg-linear-to-b from-brand-50 via-white to-white"></div>
        <div aria-hidden="true" class="absolute -top-40 left-1/2 -z-10 size-[44rem] -translate-x-1/2 rounded-full bg-brand-100/60 blur-3xl"></div>
        <div class="container-page py-14 sm:py-20">
            <p class="eyebrow text-center">{{ config('app.name') }}</p>
            <h1 class="section-title text-center">{{ __('site.search.all_hotels') }}</h1>
            <p class="lead mx-auto mt-3 max-w-2xl text-center">{{ __('site.search.all_hotels_intro') }}</p>
            <x-site.search-form :action="route('search')" class="mx-auto mt-10 max-w-[58rem]" />
        </div>
    </section>

    <section class="container-page py-14 sm:py-16">
        <h2 class="text-[1.5rem] leading-tight font-bold tracking-[-0.02em] text-ink sm:text-[1.75rem]">{{ __('site.home.our_hotels') }}</h2>

        <ul class="mt-8 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($siteHotels as $hotel)
                @php
                    $photo = $hotel->imageUrl(\App\Domain\Hotel\Hotel::PHOTO, 'thumb');
                    $logo = $hotel->imageUrl('logo', 'thumb');
                @endphp
                <li class="group relative flex flex-col">
                    <div class="relative overflow-hidden rounded-photo bg-soft">
                        @if ($photo)
                            <img src="{{ $photo }}" alt="" loading="lazy" class="aspect-[20/19] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
                        @else
                            <div class="flex aspect-[20/19] w-full items-center justify-center text-subtle" aria-hidden="true">
                                <x-site.icon name="building" class="size-12" :stroke="1.25" />
                            </div>
                        @endif
                        @if ($logo)
                            <span class="absolute bottom-3 left-3 flex h-12 items-center rounded-xl bg-white/95 px-3 shadow-badge">
                                <img src="{{ $logo }}" alt="" class="h-8 w-auto" loading="lazy">
                            </span>
                        @endif
                    </div>
                    <h3 class="mt-3 text-[0.9375rem] leading-5 font-semibold text-ink">{{ $hotel->name }}</h3>
                    @if ($hotel->address)
                        <p class="mt-1 line-clamp-2 text-sm leading-5 text-muted">{{ $hotel->address }}</p>
                    @endif
                    @if ($hotel->url())
                        <a href="{{ $hotel->url() }}" class="mt-2 inline-flex items-center gap-1 self-start text-sm font-semibold text-ink underline underline-offset-[3px] after:absolute after:inset-0 after:rounded-photo focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">
                            {{ __('site.home.visit') }}
                            <span class="sr-only">{{ $hotel->name }}</span>
                            <x-site.icon name="arrow-up-right" class="size-4" :stroke="2" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.site>
