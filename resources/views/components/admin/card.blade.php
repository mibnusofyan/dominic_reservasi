@props(['title', 'id' => null])

@php($headingId = $id ?? 'kartu-'.\Illuminate\Support\Str::slug($title))

<section aria-labelledby="{{ $headingId }}" {{ $attributes->class('rounded-lg border border-slate-200 bg-white p-5 sm:p-6') }}>
    <h2 id="{{ $headingId }}" class="text-[1.0625rem] leading-6 font-semibold text-ink">{{ $title }}</h2>
    <div class="mt-4 text-sm text-ink-soft">{{ $slot }}</div>
</section>
