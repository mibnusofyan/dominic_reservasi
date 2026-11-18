@php
    use App\Http\Admin\Controllers\CatalogItemController;

    $editing = $item->exists;
    $singular = $labels['singular'];
@endphp

{{-- Tambah dan ubah fasilitas, paket, atau promo hotel aktif (matriks fitur E-16). --}}
<x-layouts.admin :title="($editing ? 'Ubah ' : 'Tambah ').$singular">
    <a href="{{ route('admin.'.$route.'.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> {{ $labels['plural'] }}</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $editing ? $item->name : ucfirst($singular).' baru' }}</h2>

    <form id="item-form" method="POST" enctype="multipart/form-data" novalidate
          action="{{ $editing ? route('admin.'.$route.'.update', ['item' => $item->id]) : route('admin.'.$route.'.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.form-field label="Nama" for="name">
            <input id="name" name="name" type="text" maxlength="{{ CatalogItemController::MAX_NAME }}" required class="admin-input"
                   value="{{ old('name', $item->name) }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
        </x-admin.form-field>

        <x-admin.form-field label="Deskripsi" for="description" hint="Teks biasa; baris baru tetap tampil sebagai baris baru di situs. Boleh dikosongkan.">
            <textarea id="description" name="description" rows="5" maxlength="{{ CatalogItemController::MAX_DESCRIPTION }}" class="admin-input"
                      aria-describedby="description-hint{{ $errors->has('description') ? ' description-error' : '' }}">{{ old('description', $item->description) }}</textarea>
        </x-admin.form-field>

        <x-admin.image-field :image="$image" />

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan' : 'Tambah '.$singular }}</button>
            <a href="{{ route('admin.'.$route.'.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card :title="'Hapus '.$singular" class="mt-4">
            <p>{{ ucfirst($singular) }} yang dihapus hilang dari situs, beserta gambarnya.</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus {{ $singular }} ini</summary>
                <form id="item-delete" method="POST" action="{{ route('admin.'.$route.'.destroy', ['item' => $item->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="admin-btn-danger">Ya, hapus {{ $singular }}</button>
                </form>
            </details>
        </x-admin.card>
    @endif
</x-layouts.admin>
