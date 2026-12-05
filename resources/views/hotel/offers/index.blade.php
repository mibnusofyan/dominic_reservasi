@php
    use App\Support\PlainText;

    // $kind: "packages" atau "promos".
    $title = __('site.'.$kind.'.title');
    $icon = $kind === 'packages' ? 'gift' : 'tag';
@endphp

<x-layouts.site :title="$title">
    <x-site.page-header :title="$title" :breadcrumbs="[$title => null]" />

    <section class="container-page pt-8 pb-16">
        @if ($offers->isEmpty())
            <x-site.empty :icon="$icon">{{ __('site.'.$kind.'.empty') }}</x-site.empty>
        @else
            <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($offers as $offer)
                    <li>
                        <x-site.content-card :title="$offer->name" :image="$offer->imageUrl('image', 'thumb')" :icon="$icon"
                                             :text="PlainText::fromHtml($offer->description)" />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.site>
