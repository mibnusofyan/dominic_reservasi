@php
    use App\Http\Admin\Controllers\HomeContentController;
    use App\Http\Admin\Controllers\SliderController;
    use App\Support\Gallery;

    $editing = $slider->exists;
    $value = fn (string $field, string $locale) => old($field.'.'.$locale, $slider->{$field}[$locale] ?? '');
    $types = implode(',', array_map(fn (string $mime): string => 'image/'.$mime, Gallery::MIMES));
@endphp

{{-- Tambah dan ubah slider beranda hotel aktif (matriks fitur E-15). --}}
<x-layouts.admin :title="$editing ? 'Ubah slider' : 'Tambah slider'">
    <a href="{{ route('admin.home-content.edit') }}#slider" class="admin-link text-sm"><span aria-hidden="true">‹</span> Konten beranda</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $editing ? 'Ubah slider' : 'Slider baru' }}</h2>

    <form id="slider-form" method="POST" enctype="multipart/form-data" novalidate
          action="{{ $editing ? route('admin.sliders.update', ['slider' => $slider->id]) : route('admin.sliders.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div>
            @if ($image !== null)
                <img src="{{ $image->hasGeneratedConversion('large') ? $image->getUrl('large') : $image->getUrl() }}" alt="Gambar slider saat ini"
                     class="aspect-[16/7] w-full max-w-xl rounded object-cover">
            @elseif ($editing)
                <p class="text-sm text-slate-600">Slider ini belum punya gambar, jadi beranda memakai foto hotel di belakang judulnya.</p>
            @endif
            <x-admin.form-field :label="$editing ? 'Ganti gambar' : 'Gambar'" for="image" class="mt-3"
                                :hint="'JPEG, PNG, atau WebP, paling besar '.(Gallery::MAX_KILOBYTES / 1024).' MB dan '.Gallery::MAX_SIDE.' × '.Gallery::MAX_SIDE.' piksel. Gambar mendatar paling cocok.'.($editing ? ' Kosongkan bila gambar tidak diganti.' : '')">
                <input id="image" name="image" type="file" accept="{{ $types }}" @if (! $editing) required @endif
                       aria-describedby="image-hint{{ $errors->has('image') ? ' image-error' : '' }}"
                       class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
            </x-admin.form-field>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            @foreach (HomeContentController::LOCALES as $locale => $language)
                <div class="space-y-4">
                    <x-admin.form-field :label="'Judul ('.$language.')'" :for="'title_'.$locale" :error="'title.'.$locale">
                        <input id="title_{{ $locale }}" name="title[{{ $locale }}]" type="text" maxlength="{{ SliderController::MAX_TITLE }}"
                               class="admin-input" value="{{ $value('title', $locale) }}">
                    </x-admin.form-field>
                    <x-admin.form-field :label="'Deskripsi ('.$language.')'" :for="'description_'.$locale" :error="'description.'.$locale">
                        <textarea id="description_{{ $locale }}" name="description[{{ $locale }}]" rows="3" maxlength="{{ SliderController::MAX_DESCRIPTION }}"
                                  class="admin-input">{{ $value('description', $locale) }}</textarea>
                    </x-admin.form-field>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-slate-500">Judul dan deskripsi boleh dikosongkan; slider lalu hanya menampilkan gambarnya.</p>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan slider' : 'Tambah slider' }}</button>
            <a href="{{ route('admin.home-content.edit') }}#slider" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card title="Hapus slider" class="mt-4">
            <p>Slider yang dihapus hilang dari beranda, beserta gambarnya.</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus slider ini</summary>
                <form id="slider-delete" method="POST" action="{{ route('admin.sliders.destroy', ['slider' => $slider->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="admin-btn-danger">Ya, hapus slider</button>
                </form>
            </details>
        </x-admin.card>
    @endif
</x-layouts.admin>
