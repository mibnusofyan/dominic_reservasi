@props(['items' => []])

{{-- Jejak lokasi. $items: label => alamat; butir terakhir adalah halaman ini (alamatnya boleh null). --}}
<nav aria-label="{{ __('site.breadcrumb') }}">
    <ol class="flex flex-wrap items-center gap-1 text-xs text-stone-500">
        <li><a href="{{ route('home') }}" class="hover:text-brand-600 hover:underline">{{ __('site.nav.home') }}</a></li>
        @foreach ($items as $label => $url)
            <li class="flex items-center gap-1">
                <span aria-hidden="true">/</span>
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" class="hover:text-brand-600 hover:underline">{{ $label }}</a>
                @else
                    <span aria-current="page" class="text-stone-700">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>

@if ($items !== [])
    <x-site.json-ld :data="\App\Support\StructuredData::breadcrumbs($items)" />
@endif
