@php
    use App\Http\Admin\Controllers\GalleryPhotoController;

    $main = $categories->whereNull('parent_id');
    $children = $categories->whereNotNull('parent_id')->groupBy('parent_id');
    $selected = (int) old('gallery_category_id', $photo->gallery_category_id);
@endphp

{{-- Ubah satu foto galeri hotel aktif (matriks fitur E-16). --}}
<x-layouts.admin title="Ubah foto galeri">
    <a href="{{ route('admin.gallery.categories.show', ['category' => $photo->gallery_category_id]) }}#foto" class="admin-link text-sm">
        <span aria-hidden="true">‹</span> {{ $photo->category->name }}
    </a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $photo->title }}</h2>

    <form id="photo-form" method="POST" enctype="multipart/form-data" novalidate action="{{ route('admin.gallery.photos.update', ['photo' => $photo->id]) }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @method('PUT')

        <x-admin.image-field :image="$image" :removable="false" />

        <x-admin.form-field label="Judul" for="title">
            <input id="title" name="title" type="text" maxlength="{{ GalleryPhotoController::MAX_TITLE }}" required class="admin-input"
                   value="{{ old('title', $photo->title) }}" @if ($errors->has('title')) aria-invalid="true" aria-describedby="title-error" @endif>
        </x-admin.form-field>

        <x-admin.form-field label="Deskripsi" for="description" hint="Teks biasa. Boleh dikosongkan.">
            <textarea id="description" name="description" rows="3" maxlength="{{ GalleryPhotoController::MAX_DESCRIPTION }}" class="admin-input"
                      aria-describedby="description-hint{{ $errors->has('description') ? ' description-error' : '' }}">{{ old('description', $photo->description) }}</textarea>
        </x-admin.form-field>

        <x-admin.form-field label="Kategori" for="gallery_category_id" hint="Foto yang dipindahkan ditaruh di akhir urutan kategori barunya.">
            <select id="gallery_category_id" name="gallery_category_id" class="admin-input max-w-md"
                    aria-describedby="gallery_category_id-hint{{ $errors->has('gallery_category_id') ? ' gallery_category_id-error' : '' }}">
                @foreach ($main as $parent)
                    <option value="{{ $parent->id }}" @selected($selected === $parent->id)>{{ $parent->name }}</option>
                    @foreach ($children->get($parent->id, collect()) as $sub)
                        <option value="{{ $sub->id }}" @selected($selected === $sub->id)>{{ $parent->name }} › {{ $sub->name }}</option>
                    @endforeach
                @endforeach
            </select>
        </x-admin.form-field>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">Simpan foto</button>
            <a href="{{ route('admin.gallery.categories.show', ['category' => $photo->gallery_category_id]) }}#foto" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    <x-admin.card title="Hapus foto" class="mt-4">
        <p>Foto yang dihapus hilang dari galeri situs, beserta berkas gambarnya.</p>
        <details class="mt-3">
            <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus foto ini</summary>
            <form id="photo-delete" method="POST" action="{{ route('admin.gallery.photos.destroy', ['photo' => $photo->id]) }}" class="mt-2">
                @csrf
                @method('DELETE')
                <button type="submit" class="admin-btn-danger">Ya, hapus foto</button>
            </form>
        </details>
    </x-admin.card>
</x-layouts.admin>
