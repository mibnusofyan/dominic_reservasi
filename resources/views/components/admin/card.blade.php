@props(['title', 'id' => null])

@php($headingId = $id ?? 'kartu-'.\Illuminate\Support\Str::slug($title))

<section aria-labelledby="{{ $headingId }}" {{ $attributes->class('rounded-lg border border-slate-200 bg-white p-5') }}>
    <h2 id="{{ $headingId }}" class="text-base font-semibold text-slate-900">{{ $title }}</h2>
    <div class="mt-3 text-sm text-slate-700">{{ $slot }}</div>
</section>
