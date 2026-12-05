@props(['photos', 'group'])

{{--
    Kisi foto galeri. Setiap foto adalah tautan ke ukuran besarnya: dengan JavaScript terbuka di penampil foto
    (bisa digeser ke foto lain dalam kelompok yang sama), tanpa JavaScript terbuka sebagai berkas gambar.
--}}
<ul {{ $attributes->class(['grid grid-cols-2 gap-x-4 gap-y-6 md:grid-cols-3 lg:grid-cols-4']) }}>
    @foreach ($photos as $photo)
        @php($image = $photo->imageSet('image')[0] ?? null)
        <li>
            @if ($image)
                <a href="{{ $image['large'] }}" data-lightbox="{{ $group }}" data-caption="{{ $photo->title }}"
                   class="group block overflow-hidden rounded-photo bg-mist focus-visible:outline-offset-4">
                    <img src="{{ $image['thumb'] }}" alt="{{ $photo->title }}" loading="lazy"
                         class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-standard group-hover:scale-[1.04]">
                </a>
            @else
                <div class="flex aspect-[4/3] w-full items-center justify-center rounded-photo bg-soft text-subtle" aria-hidden="true">
                    <x-site.icon name="photo" class="size-9" :stroke="1.25" />
                </div>
            @endif
            <p class="mt-2.5 text-sm leading-5 font-medium text-ink">{{ $photo->title }}</p>
        </li>
    @endforeach
</ul>
