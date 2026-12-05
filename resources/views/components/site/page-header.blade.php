@props(['title', 'breadcrumbs' => []])

{{-- Kepala halaman isi: jejak lokasi, judul, dan isi tambahan (misalnya formulir cari), di atas latar putih. --}}
<section {{ $attributes->class(['container-page pt-6 pb-2 sm:pt-8']) }}>
    <x-site.breadcrumbs :items="$breadcrumbs" />
    <h1 class="section-title mt-2">{{ $title }}</h1>
    {{ $slot }}
</section>
