@php
    use App\Support\PlainText;

    $content = PlainText::fromHtml($event->content);
    $image = $event->imageSet('image')[0] ?? null;
@endphp

<x-layouts.site :title="$event->title" :description="PlainText::excerpt($event->content, 155) ?: null"
                :image="\App\Support\StructuredData::absolute($image['large'] ?? null)">
    <x-site.page-header :title="$event->title" :breadcrumbs="[__('site.events.title') => route('events.index'), $event->title => null]">
        <x-site.event-date :event="$event" class="mt-2" />
    </x-site.page-header>

    <article class="mx-auto max-w-3xl px-4 py-12">
        @if ($image)
            <a href="{{ $image['large'] }}" data-lightbox="event" data-caption="{{ $event->title }}" class="block overflow-hidden rounded-sm">
                <img src="{{ $image['large'] }}" alt="" class="w-full object-cover">
            </a>
        @endif

        @if ($content !== '')
            <p class="mt-8 leading-relaxed whitespace-pre-line text-stone-700">{{ $content }}</p>
        @endif

        <p class="mt-10">
            <a href="{{ route('events.index') }}" class="text-sm font-bold text-brand-600 hover:underline">&larr; {{ __('site.events.back') }}</a>
        </p>
    </article>
</x-layouts.site>
