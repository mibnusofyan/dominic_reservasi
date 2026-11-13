@props(['name', 'label', 'type' => 'text', 'value' => null])

{{-- Satu kolom formulir: label, input, dan pesan salahnya. --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->class(['mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm']) }}>
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>
