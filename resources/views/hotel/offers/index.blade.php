@php
    use App\Support\PlainText;

    // $kind: "packages" atau "promos".
    $title = __('site.'.$kind.'.title');
@endphp

<x-layouts.site :title="$title">
    <x-site.page-header :title="$title" :breadcrumbs="[$title => null]" />

    <section class="mx-auto max-w-6xl px-4 py-12">
        @if ($offers->isEmpty())
            <x-site.empty>{{ __('site.'.$kind.'.empty') }}</x-site.empty>
        @else
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($offers as $offer)
                    <li>
                        <x-site.content-card :title="$offer->name" :image="$offer->imageUrl('image', 'thumb')"
                                             :text="PlainText::fromHtml($offer->description)" />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.site>
