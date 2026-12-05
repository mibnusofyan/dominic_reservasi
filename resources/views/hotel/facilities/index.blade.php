@php
    use App\Support\PlainText;
@endphp

<x-layouts.site :title="__('site.facilities.title')" :description="__('site.facilities.meta', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.facilities.title')" :breadcrumbs="[__('site.facilities.title') => null]" />

    @if ($facilities->isEmpty() && $galleryCards->isEmpty())
        <div class="container-page pt-8 pb-16">
            <x-site.empty icon="sparkles">{{ __('site.facilities.empty') }}</x-site.empty>
        </div>
    @endif

    @if ($facilities->isNotEmpty())
        <section class="container-page pt-8 pb-14" aria-labelledby="daftar-fasilitas">
            <h2 id="daftar-fasilitas" class="sr-only">{{ __('site.facilities.title') }}</h2>
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($facilities as $facility)
                    <li>
                        <x-site.content-card heading="h3" :title="$facility->name" :image="$facility->imageUrl('image', 'thumb')"
                                             :text="PlainText::fromHtml($facility->description)" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($galleryCards->isNotEmpty())
        <x-site.section :title="__('site.facilities.gallery')" class="border-t border-line-soft">
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($galleryCards as $card)
                    @php($cover = $card['cover']?->imageUrl('image', 'thumb'))
                    <li class="group relative">
                        <div class="overflow-hidden rounded-photo bg-mist">
                            @if ($cover)
                                <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
                            @else
                                <div class="flex aspect-[4/3] w-full items-center justify-center bg-soft text-subtle" aria-hidden="true">
                                    <x-site.icon name="photo" class="size-10" :stroke="1.25" />
                                </div>
                            @endif
                        </div>
                        <h3 class="mt-3 text-base leading-snug font-semibold text-ink">
                            <a href="{{ route('gallery.show', $card['category']->urlKey()) }}" class="after:absolute after:inset-0 after:rounded-photo focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">
                                {{ $card['category']->name }}
                            </a>
                        </h3>
                        <p class="mt-0.5 flex items-center gap-1.5 text-sm text-muted">
                            <x-site.icon name="photo" class="size-4" />
                            {{ trans_choice('site.facilities.photos', $card['count'], ['count' => $card['count']]) }}
                        </p>
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif
</x-layouts.site>
