@props(['title', 'tone' => 'white', 'id' => null, 'width' => 'page'])

{{--
    Satu bagian halaman: judul rata kiri dengan tautan "lihat semua" opsional di kanannya (slot action), seperti
    baris kategori di beranda Airbnb. Nada 'grey' memberi latar abu lembut.
--}}
<section @if ($id) id="{{ $id }}" @endif
    {{ $attributes->class(['py-12 sm:py-16', 'bg-white' => $tone === 'white', 'bg-soft' => $tone === 'grey']) }}>
    <div @class(['container-page' => $width === 'page', 'container-narrow' => $width === 'narrow'])>
        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <h2 class="text-[1.5rem] leading-tight font-bold tracking-[-0.02em] text-ink sm:text-[1.75rem]">{{ $title }}</h2>
            @isset($action)
                <div class="shrink-0">{{ $action }}</div>
            @endisset
        </div>

        <div class="mt-6 sm:mt-8">
            {{ $slot }}
        </div>
    </div>
</section>
