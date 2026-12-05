@props(['items' => []])

{{-- Jejak lokasi. $items: label => alamat; butir terakhir adalah halaman ini (alamatnya boleh null). --}}
<nav aria-label="{{ __('site.breadcrumb') }}">
    <ol class="flex flex-wrap items-center gap-1.5 text-sm text-muted">
        <li><a href="{{ route('home') }}" class="hover:text-ink hover:underline">{{ __('site.nav.home') }}</a></li>
        @foreach ($items as $label => $url)
            <li class="flex items-center gap-1.5">
                <x-site.icon name="chevron-right" class="size-3.5 text-subtle" :stroke="2" />
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" class="hover:text-ink hover:underline">{{ $label }}</a>
                @else
                    <span aria-current="page" class="font-medium text-ink">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>

@if ($items !== [])
    <x-site.json-ld :data="\App\Support\StructuredData::breadcrumbs($items)" />
@endif
