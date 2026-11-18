@props(['image' => null, 'required' => false, 'removable' => true])

@php
    use App\Support\Gallery;

    $types = implode(',', array_map(fn (string $mime): string => 'image/'.$mime, Gallery::MIMES));
    $hint = 'JPEG, PNG, atau WebP, paling besar '.(Gallery::MAX_KILOBYTES / 1024).' MB dan '.Gallery::MAX_SIDE.' × '.Gallery::MAX_SIDE.' piksel.'
        .($image !== null ? ' Kosongkan bila gambar tidak diganti.' : '');
@endphp

{{-- Isian satu gambar (App\Support\Gallery::fileRules): pratinjau gambar sekarang, unggah gambar pengganti, dan bila
     boleh, pilihan menghapus gambarnya. --}}
<div {{ $attributes }}>
    @if ($image !== null)
        <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt="Gambar saat ini"
             class="aspect-[4/3] w-full max-w-xs rounded object-cover">
    @endif
    <x-admin.form-field :label="$image !== null ? 'Ganti gambar' : 'Gambar'" for="image" :class="$image !== null ? 'mt-3' : ''" :hint="$hint">
        <input id="image" name="image" type="file" accept="{{ $types }}" @if ($required) required @endif
               aria-describedby="image-hint{{ $errors->has('image') ? ' image-error' : '' }}"
               class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
    </x-admin.form-field>
    @if ($image !== null && $removable)
        <label class="mt-2 flex items-center gap-2 text-sm">
            <input type="checkbox" name="remove_image" value="1">
            Hapus gambar ini
        </label>
    @endif
</div>
