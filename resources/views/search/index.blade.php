{{-- Pencarian kamar di semua hotel (matriks fitur C-02). Setiap kamar ditautkan ke situs hotelnya. --}}
<x-layouts.site :title="__('site.search.all_hotels')" :description="__('site.search.all_hotels_intro')">
    <x-site.page-header :title="__('site.search.all_hotels')" :breadcrumbs="[__('site.search.all_hotels') => null]">
        <x-site.search-form :action="route('search')" :stay="$stay" class="mt-6 max-w-[58rem]" />
    </x-site.page-header>

    <section class="container-page pt-8 pb-16">
        @if ($stay === null)
            <x-site.empty icon="search">{{ __('site.search.all_hotels_intro') }}</x-site.empty>
        @else
            <x-site.search-results :results="$results" :stay="$stay" :order="$order" :urls="$urls" :show-hotel="true" />
        @endif
    </section>
</x-layouts.site>
