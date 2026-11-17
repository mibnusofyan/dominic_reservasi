{{-- Pencarian kamar di semua hotel (matriks fitur C-02). Setiap kamar ditautkan ke situs hotelnya. --}}
<x-layouts.site :title="__('site.search.all_hotels')" :description="__('site.search.all_hotels_intro')">
    <x-site.page-header :title="__('site.search.all_hotels')" :breadcrumbs="[__('site.search.all_hotels') => null]">
        <x-site.search-form :action="route('search')" :stay="$stay" class="mt-6 shadow-none" />
    </x-site.page-header>

    <section class="mx-auto max-w-6xl px-4 py-12">
        @if ($stay === null)
            <p class="text-stone-600">{{ __('site.search.all_hotels_intro') }}</p>
        @else
            <x-site.search-results :results="$results" :stay="$stay" :order="$order" :urls="$urls" :show-hotel="true" />
        @endif
    </section>
</x-layouts.site>
