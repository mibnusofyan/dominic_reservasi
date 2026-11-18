@php
    use App\Http\Admin\Controllers\GalleryCategoryController;

    $createErrors = $errors->getBag('create');
    $fromCreate = old('form') === 'create';
@endphp

{{-- Kategori galeri hotel aktif (matriks fitur E-16, A-06): kategori utama dengan subkategorinya, dua tingkat. --}}
<x-layouts.admin title="Galeri">
    <x-admin.card title="Tambah kategori">
        <form id="category-create" method="POST" action="{{ route('admin.gallery.categories.store') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <input type="hidden" name="form" value="create">
            <div class="min-w-64 flex-1">
                <label for="new-category" class="block text-xs font-medium text-slate-600">Nama kategori</label>
                <input id="new-category" name="name" type="text" maxlength="{{ GalleryCategoryController::MAX_NAME }}" required class="admin-input mt-1"
                       value="{{ $fromCreate ? old('name') : '' }}" @if ($createErrors->has('name')) aria-invalid="true" aria-describedby="new-category-error" @endif>
            </div>
            <div class="min-w-56">
                <label for="new-parent" class="block text-xs font-medium text-slate-600">Letak</label>
                <select id="new-parent" name="parent_id" class="admin-input mt-1"
                        @if ($createErrors->has('parent_id')) aria-invalid="true" aria-describedby="new-parent-error" @endif>
                    <option value="">Kategori utama</option>
                    @foreach ($main as $category)
                        <option value="{{ $category->id }}" @selected($fromCreate && (int) old('parent_id') === $category->id)>Subkategori dari {{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="admin-btn">Tambah</button>
        </form>
        @foreach (['name' => 'new-category', 'parent_id' => 'new-parent'] as $field => $input)
            @if ($createErrors->has($field))
                <p id="{{ $input }}-error" class="mt-2 text-sm text-red-700">{{ $createErrors->first($field) }}</p>
            @endif
        @endforeach
        <p class="mt-2 text-xs text-slate-500">
            Kategori utama tampil sebagai kartu di halaman fasilitas situs hotel; subkategori tampil sebagai bagian di halaman kategori utamanya.
        </p>
    </x-admin.card>

    @if ($main->isEmpty())
        <x-admin.empty class="mt-4">Belum ada kategori galeri di hotel ini.</x-admin.empty>
    @else
        <ol class="mt-4 space-y-3" aria-label="Kategori utama">
            @foreach ($main as $category)
                @php
                    $subs = $children->get($category->id, collect());
                    $total = $category->items_count + $subs->sum('items_count');
                @endphp
                <li class="rounded-lg border border-slate-200 bg-white">
                    <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <x-admin.move-buttons :action="route('admin.gallery.categories.move', ['category' => $category->id])" :label="$category->name"
                                              :first="$loop->first" :last="$loop->last" />
                        <div class="min-w-48 flex-1">
                            <a href="{{ route('admin.gallery.categories.show', ['category' => $category->id]) }}" class="admin-link">{{ $category->name }}</a>
                            <div class="text-xs text-slate-500">
                                {{ $category->items_count }} foto{{ $subs->isNotEmpty() ? ' · '.$subs->count().' subkategori · '.$total.' foto seluruhnya' : '' }}
                            </div>
                        </div>
                        @if ($total === 0)
                            <x-admin.badge tone="amber">Belum tampil di situs</x-admin.badge>
                        @endif
                    </div>
                    @if ($subs->isNotEmpty())
                        <ol class="divide-y divide-slate-100 border-t border-slate-100 pl-8" aria-label="Subkategori {{ $category->name }}">
                            @foreach ($subs as $sub)
                                <li class="flex flex-wrap items-center gap-3 px-4 py-2">
                                    <x-admin.move-buttons :action="route('admin.gallery.categories.move', ['category' => $sub->id])" :label="$sub->name"
                                                          :first="$loop->first" :last="$loop->last" />
                                    <div class="min-w-48 flex-1">
                                        <a href="{{ route('admin.gallery.categories.show', ['category' => $sub->id]) }}" class="admin-link">{{ $sub->name }}</a>
                                        <span class="text-xs text-slate-500">· {{ $sub->items_count }} foto</span>
                                    </div>
                                    @if ($sub->items_count === 0)
                                        <x-admin.badge>Kosong</x-admin.badge>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.admin>
