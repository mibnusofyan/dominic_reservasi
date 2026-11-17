@php
    use App\Support\StaySearch;

    $urls = $results->mapWithKeys(fn ($result) => [
        $result->room->id => route('rooms.show', ['room' => $result->room->urlKey()] + StaySearch::query($stay)),
    ])->all();
@endphp

{{-- Hasil formulir cari kamar di situs hotel: ketersediaan dan harga seluruh masa menginap. --}}
<x-layouts.site :title="__('site.rooms.title')" :description="__('site.rooms.meta_list', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.rooms.title')" :breadcrumbs="[__('site.rooms.title') => null]">
        <x-site.search-form :stay="$stay" class="mt-6 shadow-none" />
    </x-site.page-header>

    <section class="mx-auto max-w-6xl px-4 py-12">
        <x-site.search-results :results="$results" :stay="$stay" :order="$order" :urls="$urls" />

        <p class="mt-2 text-sm">
            <a href="{{ route('search', StaySearch::query($stay)) }}" class="text-brand-600 hover:underline">{{ __('site.search.other_hotels') }}</a>
        </p>
    </section>
</x-layouts.site>
