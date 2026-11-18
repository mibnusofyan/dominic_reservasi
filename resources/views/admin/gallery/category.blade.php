@php
    use App\Http\Admin\Controllers\GalleryCategoryController;
    use App\Http\Admin\Controllers\GalleryPhotoController;
    use App\Support\Gallery;

    $bag = $errors->getBag('images');
    $uploadErrors = collect($bag->messages())->flatten()->unique();
    $space = max(0, GalleryPhotoController::MAX_PER_CATEGORY - $photos->count());
    $types = implode(',', array_map(fn (string $mime): string => 'image/'.$mime, Gallery::MIMES));
    $hasSubcategories = $subcategories->isNotEmpty();
    $empty = $photos->isEmpty() && ! $hasSubcategories;
@endphp

{{-- Satu kategori galeri hotel aktif: fotonya, subkategorinya, pengaturannya, dan penghapusannya (matriks fitur E-16). --}}
<x-layouts.admin :title="'Galeri: '.$category->name">
    <nav aria-label="Letak kategori" class="text-sm">
        <a href="{{ route('admin.gallery.index') }}" class="admin-link">Galeri</a>
        @if ($category->parent !== null)
            <span aria-hidden="true">›</span>
            <a href="{{ route('admin.gallery.categories.show', ['category' => $category->parent->id]) }}" class="admin-link">{{ $category->parent->name }}</a>
        @endif
    </nav>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $category->name }}</h2>
    <p class="text-sm text-slate-600">{{ $category->parent === null ? 'Kategori utama' : 'Subkategori dari '.$category->parent->name }}</p>

    <x-admin.card title="Foto" id="foto" class="mt-4 scroll-mt-4">
        @if ($photos->isEmpty())
            <p>Belum ada foto di kategori ini.</p>
        @else
            <p>Urutan di sini sama dengan urutan foto di situs.</p>
            <ol class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($photos as $photo)
                    @php
                        $image = $photo->getFirstMedia('image');
                    @endphp
                    <li class="rounded-md border border-slate-200 p-2">
                        @if ($image !== null)
                            <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt="{{ $photo->title }}"
                                 loading="lazy" class="aspect-[4/3] w-full rounded object-cover">
                        @endif
                        <a href="{{ route('admin.gallery.photos.edit', ['photo' => $photo->id]) }}" class="admin-link mt-1 block truncate text-sm">{{ $photo->title }}</a>
                        <div class="mt-2 flex items-center justify-between gap-2">
                            <x-admin.move-buttons :action="route('admin.gallery.photos.move', ['photo' => $photo->id])" :label="$photo->title"
                                                  :first="$loop->first" :last="$loop->last" />
                            <details class="text-right">
                                <summary class="cursor-pointer text-xs text-red-700">Hapus<span class="sr-only"> {{ $photo->title }}</span></summary>
                                <form method="POST" action="{{ route('admin.gallery.photos.destroy', ['photo' => $photo->id]) }}" class="mt-1">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="admin-btn-danger px-2 py-1 text-xs">Ya, hapus</button>
                                </form>
                            </details>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($space > 0)
            <form id="photo-upload" method="POST" action="{{ route('admin.gallery.photos.store', ['category' => $category->id]) }}" enctype="multipart/form-data" class="mt-4 space-y-2">
                @csrf
                <label for="images" class="block text-sm font-medium text-slate-800">Tambah foto</label>
                <input id="images" name="images[]" type="file" multiple accept="{{ $types }}" required
                       aria-describedby="images-hint{{ $uploadErrors->isNotEmpty() ? ' images-error' : '' }}"
                       class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
                <p id="images-hint" class="text-xs text-slate-500">
                    Paling banyak {{ GalleryPhotoController::MAX_PER_UPLOAD }} foto sekali unggah; JPEG, PNG, atau WebP, paling besar
                    {{ Gallery::MAX_KILOBYTES / 1024 }} MB dan {{ Gallery::MAX_SIDE }} × {{ Gallery::MAX_SIDE }} piksel per foto. Judul diambil dari nama berkas.
                </p>
                @if ($uploadErrors->isNotEmpty())
                    <div id="images-error" class="space-y-1">
                        @foreach ($uploadErrors as $message)
                            <p class="text-sm text-red-700">{{ $message }}</p>
                        @endforeach
                    </div>
                @endif
                <button type="submit" class="admin-btn">Unggah</button>
            </form>
        @else
            <p class="mt-4 text-sm text-slate-600">Kategori ini sudah berisi {{ GalleryPhotoController::MAX_PER_CATEGORY }} foto, batas paling banyak.</p>
        @endif
    </x-admin.card>

    @if ($hasSubcategories)
        <x-admin.card title="Subkategori" class="mt-4">
            <ul class="space-y-1">
                @foreach ($subcategories as $sub)
                    <li>
                        <a href="{{ route('admin.gallery.categories.show', ['category' => $sub->id]) }}" class="admin-link">{{ $sub->name }}</a>
                        <span class="text-xs text-slate-500">· {{ $sub->items_count }} foto</span>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    @endif

    <x-admin.card title="Pengaturan kategori" class="mt-4">
        <form id="category-form" method="POST" action="{{ route('admin.gallery.categories.update', ['category' => $category->id]) }}" class="space-y-4" novalidate>
            @csrf
            @method('PUT')
            <x-admin.form-field label="Nama kategori" for="name">
                <input id="name" name="name" type="text" maxlength="{{ GalleryCategoryController::MAX_NAME }}" required class="admin-input max-w-md"
                       value="{{ old('name', $category->name) }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
            </x-admin.form-field>
            <x-admin.form-field label="Letak" for="parent_id" error="parent_id"
                                :hint="$hasSubcategories ? 'Kategori ini punya subkategori, jadi tetap kategori utama.' : null">
                <select id="parent_id" name="parent_id" class="admin-input max-w-md"
                        @if ($hasSubcategories) disabled aria-describedby="parent_id-hint" @elseif ($errors->has('parent_id')) aria-invalid="true" aria-describedby="parent_id-error" @endif>
                    <option value="">Kategori utama</option>
                    @foreach ($parents as $parent)
                        <option value="{{ $parent->id }}" @selected((int) old('parent_id', $category->parent_id) === $parent->id)>Subkategori dari {{ $parent->name }}</option>
                    @endforeach
                </select>
            </x-admin.form-field>
            <button type="submit" class="admin-btn">Simpan kategori</button>
        </form>
    </x-admin.card>

    <x-admin.card title="Hapus kategori" class="mt-4">
        @if ($empty)
            <p>Kategori ini kosong, jadi bisa dihapus.</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus kategori ini</summary>
                <form id="category-delete" method="POST" action="{{ route('admin.gallery.categories.destroy', ['category' => $category->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="admin-btn-danger">Ya, hapus kategori</button>
                </form>
            </details>
        @else
            <p>
                Kategori yang masih berisi foto atau subkategori tidak bisa dihapus. Pindahkan atau hapus fotonya, dan pindahkan
                atau hapus subkategorinya, dulu.
            </p>
        @endif
    </x-admin.card>
</x-layouts.admin>
