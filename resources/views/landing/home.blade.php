<x-layouts.site>
    <x-site.json-ld :data="\App\Support\StructuredData::organization(config('app.name'), $siteHotels)" />

    {{-- Pencarian kamar di semua hotel (matriks fitur C-02). --}}
    <section class="border-b border-stone-200 bg-stone-100">
        <div class="mx-auto max-w-6xl px-4 py-12">
            <h1 class="section-title text-center">{{ __('site.search.all_hotels') }}</h1>
            <p class="mx-auto mt-3 max-w-2xl text-center text-sm text-stone-600">{{ __('site.search.all_hotels_intro') }}</p>
            <x-site.search-form :action="route('search')" class="mt-8" />
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16">
        <h2 class="section-title text-center">{{ __('site.home.our_hotels') }}</h2>

        <ul class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($siteHotels as $hotel)
                <li class="flex flex-col rounded-sm border border-stone-200 bg-white p-6">
                    @if ($logo = $hotel->imageUrl('logo', 'thumb'))
                        <img src="{{ $logo }}" alt="" class="h-14 w-auto self-start" loading="lazy">
                    @endif
                    <h2 class="mt-4 font-display text-lg font-bold text-stone-800">{{ $hotel->name }}</h2>
                    @if ($hotel->address)
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-stone-600">{{ $hotel->address }}</p>
                    @endif
                    @if ($hotel->url())
                        <a href="{{ $hotel->url() }}" class="btn-brand mt-5 self-start">
                            {{ __('site.home.visit') }}
                            <span class="sr-only">{{ $hotel->name }}</span>
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.site>
