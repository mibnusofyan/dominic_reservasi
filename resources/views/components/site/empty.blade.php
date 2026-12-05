@props(['icon' => 'info'])

{{-- Keadaan kosong: ikon dalam lingkaran dan satu kalimat penjelasan, seperti keadaan kosong Airbnb. --}}
<div {{ $attributes->class(['flex flex-col items-center rounded-card bg-soft px-6 py-12 text-center']) }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-white text-ink shadow-badge" aria-hidden="true">
        <x-site.icon :name="$icon" class="size-5.5" :stroke="1.5" />
    </span>
    <p class="mt-4 max-w-md text-base leading-relaxed text-ink-soft">{{ $slot }}</p>
</div>
