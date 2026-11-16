@php
    use App\Support\PlainText;
@endphp

<x-layouts.site :title="__('site.facilities.title')" :description="__('site.facilities.meta', ['hotel' => $hotel->name])">
    <x-site.page-header :title="__('site.facilities.title')" :breadcrumbs="[__('site.facilities.title') => null]" />

    @if ($facilities->isEmpty() && $galleryCards->isEmpty())
        <div class="mx-auto max-w-6xl px-4 py-12">
            <x-site.empty>{{ __('site.facilities.empty') }}</x-site.empty>
        </div>
    @endif

    @if ($facilities->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 py-12" aria-labelledby="daftar-fasilitas">
            <h2 id="daftar-fasilitas" class="sr-only">{{ __('site.facilities.title') }}</h2>
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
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
        <x-site.section :title="__('site.facilities.gallery')" tone="grey">
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($galleryCards as $card)
                    @php($cover = $card['cover']?->imageUrl('image', 'thumb'))
                    <li class="relative overflow-hidden rounded-sm border border-stone-200 bg-white transition-shadow focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md">
                        @if ($cover)
                            <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
                        @else
                            <div class="aspect-[4/3] w-full bg-stone-200" aria-hidden="true"></div>
                        @endif
                        <div class="p-5">
                            <h3 class="font-display text-lg font-bold text-stone-800">
                                <a href="{{ route('gallery.show', $card['category']->urlKey()) }}" class="after:absolute after:inset-0 hover:text-brand-600 focus-visible:outline-none">
                                    {{ $card['category']->name }}
                                </a>
                            </h3>
                            <p class="mt-1 text-sm text-stone-500">{{ trans_choice('site.facilities.photos', $card['count'], ['count' => $card['count']]) }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif
</x-layouts.site>
