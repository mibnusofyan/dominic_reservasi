<x-layouts.site :title="__('site.rooms.title')" :description="__('site.rooms.meta_list', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.rooms.title')" :breadcrumbs="[__('site.rooms.title') => null]">
        <x-site.search-form :check-in="$checkIn" class="mt-6 shadow-none" />
    </x-site.page-header>

    <section class="mx-auto max-w-6xl px-4 py-12">
        <p class="text-sm text-stone-600">
            {{ __('site.rooms.prices_for', ['date' => $checkIn->translatedFormat('j F Y')]) }}
        </p>

        @if ($rooms->isEmpty())
            <x-site.empty class="mt-8">{{ __('site.rooms.empty') }}</x-site.empty>
        @else
            <ul class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($rooms as $room)
                    <li><x-site.room-card :room="$room" heading="h2" :check-in="$checkIn" /></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.site>
