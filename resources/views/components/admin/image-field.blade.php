@props(['image' => null, 'required' => false, 'removable' => true, 'name' => 'image', 'label' => 'Gambar', 'hint' => null])

@php
    use App\Support\Gallery;

    $types = implode(',', array_map(fn (string $mime): string => 'image/'.$mime, Gallery::MIMES));
    $hint = ($hint !== null ? $hint.' ' : '').'JPEG, PNG, atau WebP, paling besar '.(Gallery::MAX_KILOBYTES / 1024).' MB dan '.Gallery::MAX_SIDE.' × '.Gallery::MAX_SIDE.' piksel.'
        .($image !== null ? ' Kosongkan bila gambar tidak diganti.' : '');
    $lower = mb_strtolower($label);
@endphp

{{-- Isian satu gambar (App\Support\Gallery::fileRules): pratinjau gambar sekarang, unggah gambar pengganti, dan bila
     boleh, pilihan menghapus gambarnya. Nama isiannya $name, dan pilihan hapusnya remove_$name. --}}
<div {{ $attributes }}>
    @if ($image !== null)
        <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt="{{ $label }} saat ini"
             class="aspect-[4/3] w-full max-w-xs rounded-lg object-cover">
    @endif
    <x-admin.form-field :label="$image !== null ? 'Ganti '.$lower : $label" :for="$name" :class="$image !== null ? 'mt-3' : ''" :hint="$hint">
        <input id="{{ $name }}" name="{{ $name }}" type="file" accept="{{ $types }}" @if ($required) required @endif
               aria-describedby="{{ $name }}-hint{{ $errors->has($name) ? ' '.$name.'-error' : '' }}"
               class="block w-full text-sm text-slate-700 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-900 file:px-3.5 file:py-2 file:text-sm file:font-semibold file:text-white">
    </x-admin.form-field>
    @if ($image !== null && $removable)
        <label class="mt-2 flex items-center gap-2 text-sm">
            <input type="checkbox" name="remove_{{ $name }}" value="1">
            Hapus {{ $lower }} ini
        </label>
    @endif
</div>
