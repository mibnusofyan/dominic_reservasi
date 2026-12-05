@props(['title', 'image' => null, 'text' => null, 'heading' => 'h2', 'icon' => 'sparkles'])

{{--
    Kartu isi: foto membulat, judul, dan keterangan, seperti kartu pengalaman Airbnb. Dipakai fasilitas, paket, dan
    promo. Isi tanpa foto memakai kartu bergaris dengan ikon.
--}}
<article {{ $attributes->class(['group flex h-full flex-col', 'card p-6' => ! $image]) }}>
    @if ($image)
        <div class="overflow-hidden rounded-photo bg-mist">
            <img src="{{ $image }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.03]">
        </div>
    @else
        <span class="flex size-11 items-center justify-center rounded-full bg-soft text-ink" aria-hidden="true">
            <x-site.icon :name="$icon" class="size-5.5" :stroke="1.5" />
        </span>
    @endif

    <div @class(['flex-1', 'mt-3.5' => $image, 'mt-4' => ! $image])>
        <{{ $heading }} class="text-base leading-snug font-semibold text-ink">{{ $title }}</{{ $heading }}>
        @if ($text)
            <p class="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-muted">{{ $text }}</p>
        @endif
        {{ $slot }}
    </div>
</article>
