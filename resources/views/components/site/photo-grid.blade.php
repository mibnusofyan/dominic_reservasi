@props(['photos', 'group'])

{{--
    Kisi foto galeri. Setiap foto adalah tautan ke ukuran besarnya: dengan JavaScript terbuka di lightbox
    (bisa digeser ke foto lain dalam kelompok yang sama), tanpa JavaScript terbuka sebagai berkas gambar.
--}}
<ul {{ $attributes->class(['grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4']) }}>
    @foreach ($photos as $photo)
        @php($image = $photo->imageSet('image')[0] ?? null)
        <li>
            @if ($image)
                <a href="{{ $image['large'] }}" data-lightbox="{{ $group }}" data-caption="{{ $photo->title }}"
                   class="group block overflow-hidden rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                    <img src="{{ $image['thumb'] }}" alt="{{ $photo->title }}" loading="lazy"
                         class="aspect-[4/3] w-full object-cover transition-transform duration-300 group-hover:scale-105">
                </a>
            @else
                <div class="aspect-[4/3] w-full rounded-sm bg-stone-200" aria-hidden="true"></div>
            @endif
            <p class="mt-2 text-sm text-stone-700">{{ $photo->title }}</p>
        </li>
    @endforeach
</ul>
