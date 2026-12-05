@php
    use App\Support\StaySearch;

    $urls = $results->mapWithKeys(fn ($result) => [
        $result->room->id => route('rooms.show', ['room' => $result->room->urlKey()] + StaySearch::query($stay)),
    ])->all();
@endphp

{{-- Hasil formulir cari kamar di situs hotel: ketersediaan dan harga seluruh masa menginap. --}}
<x-layouts.site :title="__('site.rooms.title')" :description="__('site.rooms.meta_list', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.rooms.title')" :breadcrumbs="[__('site.rooms.title') => null]">
        <x-site.search-form :stay="$stay" class="mt-6 max-w-[58rem]" />
    </x-site.page-header>

    <section class="container-page pt-8 pb-16">
        <x-site.search-results :results="$results" :stay="$stay" :order="$order" :urls="$urls" />

        <a href="{{ route('search', StaySearch::query($stay)) }}" class="mt-6 flex items-center justify-between gap-4 rounded-card border border-line p-5 transition-shadow duration-200 hover:shadow-card sm:max-w-xl">
            <span class="flex items-center gap-4">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-600"><x-site.icon name="building" /></span>
                <span class="font-semibold text-ink">{{ __('site.search.other_hotels') }}</span>
            </span>
            <x-site.icon name="chevron-right" class="size-5 text-muted" :stroke="2" />
        </a>
    </section>
</x-layouts.site>
