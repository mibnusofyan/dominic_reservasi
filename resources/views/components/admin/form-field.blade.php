@props(['label', 'for', 'hint' => null, 'error' => null])

{{-- Satu isian formulir admin: label, isian dari slot, keterangan, dan pesan salahnya. Isian di slot sebaiknya menautkan
     keterangan dan pesan salah lewat aria-describedby="{for}-hint {for}-error". --}}
@php($errorKey = $error ?? $for)

<div {{ $attributes }}>
    <label for="{{ $for }}" class="block text-sm font-semibold text-ink">{{ $label }}</label>
    <div class="mt-1.5">{{ $slot }}</div>
    @if ($hint !== null)
        <p id="{{ $for }}-hint" class="mt-1.5 text-xs leading-5 text-muted">{{ $hint }}</p>
    @endif
    @error($errorKey)
        <p id="{{ $for }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>
