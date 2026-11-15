<x-layouts.site :title="__('site.rooms.title')">
    <section class="bg-stone-100 py-8">
        <div class="mx-auto max-w-6xl px-4">
            <h1 class="section-title">{{ __('site.rooms.title') }}</h1>
            <x-site.search-form :check-in="$checkIn" class="mt-6 shadow-none" />
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-12">
        <p class="text-sm text-stone-600">
            {{ __('site.rooms.prices_for', ['date' => $checkIn->translatedFormat('j F Y')]) }}
        </p>

        @if ($rooms->isEmpty())
            <p class="mt-8 rounded-sm border border-stone-200 bg-stone-50 p-6 text-stone-600">{{ __('site.rooms.empty') }}</p>
        @else
            <ul class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($rooms as $room)
                    <li><x-site.room-card :room="$room" heading="h2" /></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.site>
