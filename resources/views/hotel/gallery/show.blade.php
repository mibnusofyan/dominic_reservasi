@php
    // Bagian pertama tanpa judul bila berisi foto milik kategori utama sendiri.
    $subsections = $sections->reject(fn ($section) => $section['category']->is($category));
@endphp

<x-layouts.site :title="$category->name" :description="__('site.gallery.meta', ['category' => $category->name, 'hotel' => $hotel->name])"
                :image="\App\Support\StructuredData::absolute($sections->first()['photos']->first()?->imageUrl('image'))">
    <x-site.page-header :title="$category->name"
                        :breadcrumbs="[__('site.facilities.title') => route('facilities.index'), $category->name => null]">
        @if ($subsections->count() > 1)
            <nav aria-label="{{ __('site.gallery.jump') }}" class="mt-5">
                <ul class="flex flex-wrap gap-2">
                    @foreach ($subsections as $section)
                        <li>
                            <a href="#sub-{{ $section['category']->id }}"
                               class="inline-block rounded-sm border border-brand-500 bg-white px-3 py-1.5 text-xs font-black tracking-wide text-brand-600 uppercase hover:bg-brand-500 hover:text-white">
                                {{ $section['category']->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </x-site.page-header>

    <div class="mx-auto max-w-6xl space-y-14 px-4 py-12">
        @forelse ($sections as $section)
            @if ($section['category']->is($category))
                <x-site.photo-grid :photos="$section['photos']" group="gallery" />
            @else
                <section id="sub-{{ $section['category']->id }}" class="scroll-mt-24" aria-labelledby="judul-{{ $section['category']->id }}">
                    <h2 id="judul-{{ $section['category']->id }}" class="font-display text-xl font-bold text-stone-800">{{ $section['category']->name }}</h2>
                    <x-site.photo-grid :photos="$section['photos']" group="gallery" class="mt-5" />
                </section>
            @endif
        @empty
            <x-site.empty>{{ __('site.gallery.empty') }}</x-site.empty>
        @endforelse
    </div>
</x-layouts.site>
