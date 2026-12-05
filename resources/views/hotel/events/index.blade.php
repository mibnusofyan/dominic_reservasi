@php
    use App\Support\PlainText;
@endphp

<x-layouts.site :title="__('site.events.title')">
    <x-site.page-header :title="__('site.events.title')" :breadcrumbs="[__('site.events.title') => null]" />

    <section class="container-page pt-8 pb-16">
        @if ($events->isEmpty())
            <x-site.empty icon="calendar">{{ __('site.events.empty') }}</x-site.empty>
        @else
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($events as $event)
                    <li>
                        <article class="group relative flex h-full flex-col">
                            <div class="overflow-hidden rounded-photo bg-mist">
                                @if ($image = $event->imageUrl('image', 'thumb'))
                                    <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
                                @else
                                    <div class="flex aspect-[4/3] w-full items-center justify-center bg-soft text-subtle" aria-hidden="true">
                                        <x-site.icon name="calendar" class="size-10" :stroke="1.25" />
                                    </div>
                                @endif
                            </div>
                            <div class="mt-3 flex-1">
                                <h2 class="text-base leading-snug font-semibold text-ink">
                                    <a href="{{ route('events.show', $event->urlKey()) }}" class="after:absolute after:inset-0 after:rounded-photo focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">
                                        {{ $event->title }}
                                    </a>
                                </h2>
                                <x-site.event-date :event="$event" class="mt-1" />
                                @if ($excerpt = PlainText::excerpt($event->content, 140))
                                    <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-muted">{{ $excerpt }}</p>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>

            <div class="mt-12">{{ $events->links() }}</div>
        @endif
    </section>
</x-layouts.site>
