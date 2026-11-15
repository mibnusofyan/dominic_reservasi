@props(['title', 'image' => null, 'text' => null, 'heading' => 'h2'])

{{-- Kartu isi sederhana: gambar, judul, dan keterangan. Dipakai fasilitas, paket, dan promo. --}}
<article {{ $attributes->class(['flex h-full flex-col overflow-hidden rounded-sm border border-stone-200 bg-white']) }}>
    @if ($image)
        <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover">
    @endif

    <div class="flex-1 p-5">
        <{{ $heading }} class="font-display text-lg font-bold text-stone-800">{{ $title }}</{{ $heading }}>
        @if ($text)
            <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-stone-600">{{ $text }}</p>
        @endif
        {{ $slot }}
    </div>
</article>
