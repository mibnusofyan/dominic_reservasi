<x-layouts.site :title="__('site.rooms.title')" :description="__('site.rooms.meta_list', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.rooms.title')" :breadcrumbs="[__('site.rooms.title') => null]">
        <x-site.search-form :check-in="$checkIn" class="mt-6 max-w-[58rem]" />
    </x-site.page-header>

    <section class="container-page pt-8 pb-16">
        <p class="flex items-center gap-2 border-b border-line-soft pb-6 text-sm text-muted">
            <x-site.icon name="calendar" class="size-4" />
            {{ __('site.rooms.prices_for', ['date' => $checkIn->translatedFormat('j F Y')]) }}
        </p>

        @if ($rooms->isEmpty())
            <x-site.empty icon="bed" class="mt-8">{{ __('site.rooms.empty') }}</x-site.empty>
        @else
            <ul class="mt-8 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($rooms as $room)
                    <li><x-site.room-card :room="$room" heading="h2" :check-in="$checkIn" /></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.site>
