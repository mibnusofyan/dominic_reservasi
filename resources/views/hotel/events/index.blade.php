@php
    use App\Support\PlainText;
@endphp

<x-layouts.site :title="__('site.events.title')">
    <x-site.page-header :title="__('site.events.title')" :breadcrumbs="[__('site.events.title') => null]" />

    <section class="mx-auto max-w-6xl px-4 py-12">
        @if ($events->isEmpty())
            <x-site.empty>{{ __('site.events.empty') }}</x-site.empty>
        @else
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($events as $event)
                    <li>
                        <article class="relative flex h-full flex-col overflow-hidden rounded-sm border border-stone-200 bg-white transition-shadow focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md">
                            @if ($image = $event->imageUrl('image', 'thumb'))
                                <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
                            @endif
                            <div class="flex-1 p-5">
                                <h2 class="font-display text-lg font-bold text-stone-800">
                                    <a href="{{ route('events.show', $event->urlKey()) }}" class="after:absolute after:inset-0 hover:text-brand-600 focus-visible:outline-none">
                                        {{ $event->title }}
                                    </a>
                                </h2>
                                <x-site.event-date :event="$event" class="mt-1" />
                                @if ($excerpt = PlainText::excerpt($event->content, 140))
                                    <p class="mt-3 text-sm leading-relaxed text-stone-600">{{ $excerpt }}</p>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>

            <div class="mt-10">{{ $events->links() }}</div>
        @endif
    </section>
</x-layouts.site>
