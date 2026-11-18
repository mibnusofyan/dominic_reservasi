@php
    use App\Http\Admin\Controllers\EventController;

    $editing = $event->exists;
@endphp

{{-- Tambah dan ubah event atau berita hotel aktif (matriks fitur E-16). --}}
<x-layouts.admin :title="$editing ? 'Ubah event' : 'Tambah event'">
    <a href="{{ route('admin.events.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Event</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $editing ? $event->title : 'Event baru' }}</h2>

    <form id="event-form" method="POST" enctype="multipart/form-data" novalidate
          action="{{ $editing ? route('admin.events.update', ['event' => $event->id]) : route('admin.events.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.form-field label="Judul" for="title">
            <input id="title" name="title" type="text" maxlength="{{ EventController::MAX_TITLE }}" required class="admin-input"
                   value="{{ old('title', $event->title) }}" @if ($errors->has('title')) aria-invalid="true" aria-describedby="title-error" @endif>
        </x-admin.form-field>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Tanggal mulai" for="starts_on" hint="Boleh dikosongkan, misalnya untuk berita.">
                <input id="starts_on" name="starts_on" type="date" class="admin-input" value="{{ old('starts_on', $event->starts_on?->toDateString()) }}"
                       aria-describedby="starts_on-hint{{ $errors->has('starts_on') ? ' starts_on-error' : '' }}">
            </x-admin.form-field>
            <x-admin.form-field label="Tanggal selesai" for="ends_on" hint="Kosongkan untuk event satu hari.">
                <input id="ends_on" name="ends_on" type="date" class="admin-input" value="{{ old('ends_on', $event->ends_on?->toDateString()) }}"
                       aria-describedby="ends_on-hint{{ $errors->has('ends_on') ? ' ends_on-error' : '' }}">
            </x-admin.form-field>
        </div>

        <x-admin.form-field label="Isi" for="content" hint="Teks biasa; baris baru tetap tampil sebagai baris baru di situs.">
            <textarea id="content" name="content" rows="10" maxlength="{{ EventController::MAX_CONTENT }}" class="admin-input"
                      aria-describedby="content-hint{{ $errors->has('content') ? ' content-error' : '' }}">{{ old('content', $event->content) }}</textarea>
        </x-admin.form-field>

        <x-admin.image-field :image="$image" />

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan event' : 'Tambah event' }}</button>
            <a href="{{ route('admin.events.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card title="Hapus event" class="mt-4">
            <p>Event yang dihapus hilang dari situs, beserta gambarnya.</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus event ini</summary>
                <form id="event-delete" method="POST" action="{{ route('admin.events.destroy', ['event' => $event->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="admin-btn-danger">Ya, hapus event</button>
                </form>
            </details>
        </x-admin.card>
    @endif
</x-layouts.admin>
