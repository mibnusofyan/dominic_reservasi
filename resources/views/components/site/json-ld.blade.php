@props(['data'])

{{-- Data terstruktur untuk mesin pencari, ditaruh di <head> lewat stack. --}}
@push('head')
    <script type="application/ld+json">{!! \App\Support\Seo::jsonLd($data) !!}</script>
@endpush
