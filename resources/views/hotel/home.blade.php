<x-layouts.site>
    <section class="mx-auto max-w-6xl px-4 py-16 text-center">
        <h1 class="section-title">{{ $hotel->name }}</h1>
        <p class="mt-4 text-stone-600">{{ __('site.home.preparing', ['hotel' => $hotel->name]) }}</p>
    </section>
</x-layouts.site>
