@props(['label', 'for'])

{{-- Satu isian di formulir filter admin: label kecil di atas isian dari slot. --}}
<div {{ $attributes }}>
    <label for="{{ $for }}" class="block text-xs font-semibold text-muted">{{ $label }}</label>
    <div class="mt-1.5">{{ $slot }}</div>
</div>
