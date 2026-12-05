@php
    // Bagian pertama tanpa judul bila berisi foto milik kategori utama sendiri.
    $subsections = $sections->reject(fn ($section) => $section['category']->is($category));
@endphp

<x-layouts.site :title="$category->name" :description="__('site.gallery.meta', ['category' => $category->name, 'hotel' => $hotel->name])"
                :image="\App\Support\StructuredData::absolute($sections->first()['photos']->first()?->imageUrl('image'))">
    <x-site.page-header :title="$category->name"
                        :breadcrumbs="[__('site.facilities.title') => route('facilities.index'), $category->name => null]">
        @if ($subsections->count() > 1)
            {{-- Lompatan ke subkategori sebagai pil, seperti baris filter Airbnb; bisa digeser di layar kecil. --}}
            <nav aria-label="{{ __('site.gallery.jump') }}" class="scrollbar-none -mx-5 mt-6 overflow-x-auto px-5 sm:mx-0 sm:px-0">
                <ul class="flex gap-2 pb-1 sm:flex-wrap">
                    @foreach ($subsections as $section)
                        <li>
                            <a href="#sub-{{ $section['category']->id }}" class="chip">{{ $section['category']->name }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </x-site.page-header>

    <div class="container-page space-y-14 pt-8 pb-16">
        @forelse ($sections as $section)
            @if ($section['category']->is($category))
                <x-site.photo-grid :photos="$section['photos']" group="gallery" />
            @else
                <section id="sub-{{ $section['category']->id }}" class="scroll-mt-28 border-t border-line-soft pt-10 first:border-t-0 first:pt-0" aria-labelledby="judul-{{ $section['category']->id }}">
                    <h2 id="judul-{{ $section['category']->id }}" class="section-heading">{{ $section['category']->name }}</h2>
                    <x-site.photo-grid :photos="$section['photos']" group="gallery" class="mt-6" />
                </section>
            @endif
        @empty
            <x-site.empty icon="photo">{{ __('site.gallery.empty') }}</x-site.empty>
        @endforelse
    </div>
</x-layouts.site>
