@php
    use App\Support\PlainText;

    $content = PlainText::fromHtml($event->content);
    $image = $event->imageSet('image')[0] ?? null;
@endphp

<x-layouts.site :title="$event->title" :description="PlainText::excerpt($event->content, 155) ?: null"
                :image="\App\Support\StructuredData::absolute($image['large'] ?? null)">
    <x-site.page-header :title="$event->title" :breadcrumbs="[__('site.events.title') => route('events.index'), $event->title => null]" class="container-narrow">
        <x-site.event-date :event="$event" class="mt-2" />
    </x-site.page-header>

    <article class="container-narrow pt-6 pb-16">
        @if ($image)
            <a href="{{ $image['large'] }}" data-lightbox="event" data-caption="{{ $event->title }}" class="group block overflow-hidden rounded-card bg-mist">
                <img src="{{ $image['large'] }}" alt="" class="max-h-[34rem] w-full object-cover transition duration-300 ease-standard group-hover:brightness-90">
            </a>
        @endif

        <div class="max-w-3xl">
            @if ($content !== '')
                <p @class(['text-lg leading-relaxed whitespace-pre-line text-ink-soft', 'mt-10' => $image, 'mt-2' => ! $image])>{{ $content }}</p>
            @endif

            <p class="mt-12 border-t border-line-soft pt-8">
                <a href="{{ route('events.index') }}" class="link inline-flex items-center gap-2 text-sm">
                    <x-site.icon name="arrow-left" class="size-4" :stroke="2" />
                    {{ __('site.events.back') }}
                </a>
            </p>
        </div>
    </article>
</x-layouts.site>
