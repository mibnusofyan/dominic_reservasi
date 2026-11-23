@php
    use App\Http\Admin\Controllers\HotelController;
@endphp

{{-- Tambah hotel (matriks fitur E-22). Hotel baru dibuat nonaktif; datanya dilengkapi di halaman hotel. --}}
<x-layouts.admin title="Tambah hotel">
    <a href="{{ route('admin.hotels.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Hotel</a>

    <form id="hotel-create" method="POST" action="{{ route('admin.hotels.store') }}" novalidate
          class="mt-4 max-w-2xl space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf

        <p class="text-sm text-slate-600">
            Hotel baru dibuat nonaktif, jadi belum tampil untuk tamu. Setelah ini lengkapi datanya dan tambahkan domainnya. Super
            admin bisa memilih hotel nonaktif di panel untuk menyiapkan kamar dan harganya, lalu mengaktifkannya.
        </p>

        <x-admin.form-field label="Kode" for="code" hint="2 sampai 10 huruf atau angka, diawali huruf, misalnya DM. Menjadi awalan kode booking dan tidak bisa diganti.">
            <input id="code" name="code" type="text" maxlength="10" required autocomplete="off" class="admin-input font-mono uppercase sm:max-w-40"
                   value="{{ old('code') }}" aria-describedby="code-hint{{ $errors->has('code') ? ' code-error' : '' }}"
                   @if ($errors->has('code')) aria-invalid="true" @endif>
        </x-admin.form-field>

        <x-admin.form-field label="Nama hotel" for="name">
            <input id="name" name="name" type="text" maxlength="{{ HotelController::MAX_NAME }}" required autocomplete="off" class="admin-input"
                   value="{{ old('name') }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
        </x-admin.form-field>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">Tambah hotel</button>
            <a href="{{ route('admin.hotels.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>
</x-layouts.admin>
