@props(['title', 'breadcrumbs' => []])

{{-- Kepala halaman isi: jejak lokasi, judul, dan isi tambahan (misalnya formulir cari). --}}
<section class="border-b border-stone-200 bg-stone-100">
    <div class="mx-auto max-w-6xl px-4 py-8">
        <x-site.breadcrumbs :items="$breadcrumbs" />
        <h1 class="section-title mt-2">{{ $title }}</h1>
        {{ $slot }}
    </div>
</section>
