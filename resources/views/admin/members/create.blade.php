{{-- Tambah member oleh staf (matriks fitur E-20): tanpa password; tamu menerima tautan untuk membuat passwordnya sendiri. --}}
<x-layouts.admin title="Tambah member">
    <a href="{{ route('admin.members.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Member</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">Member baru</h2>
    <p class="mt-1 max-w-2xl text-sm text-slate-600">
        Tamu menerima email berisi tautan untuk membuat passwordnya sendiri di situs {{ $adminActiveHotel?->name }}. Staf tidak
        menetapkan password tamu, dan persetujuan email promosi hanya bisa diberikan tamu lewat profilnya.
    </p>

    <form id="member-form" method="POST" action="{{ route('admin.members.store') }}" novalidate
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Nama depan" for="first_name">
                <input id="first_name" name="first_name" type="text" maxlength="50" required autocomplete="off" class="admin-input"
                       value="{{ old('first_name') }}" @if ($errors->has('first_name')) aria-invalid="true" aria-describedby="first_name-error" @endif>
            </x-admin.form-field>
            <x-admin.form-field label="Nama belakang" for="last_name" hint="Tidak wajib.">
                <input id="last_name" name="last_name" type="text" maxlength="100" autocomplete="off" class="admin-input"
                       value="{{ old('last_name') }}" aria-describedby="last_name-hint{{ $errors->has('last_name') ? ' last_name-error' : '' }}"
                       @if ($errors->has('last_name')) aria-invalid="true" @endif>
            </x-admin.form-field>
        </div>

        <x-admin.form-field label="Email" for="email" hint="Tautan untuk membuat password dikirim ke alamat ini.">
            <input id="email" name="email" type="email" maxlength="150" required autocomplete="off" class="admin-input"
                   value="{{ old('email') }}" aria-describedby="email-hint{{ $errors->has('email') ? ' email-error' : '' }}"
                   @if ($errors->has('email')) aria-invalid="true" @endif>
        </x-admin.form-field>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Telepon" for="phone" hint="Tidak wajib; tamu diminta mengisinya sebelum checkout.">
                <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="off" class="admin-input"
                       value="{{ old('phone') }}" aria-describedby="phone-hint{{ $errors->has('phone') ? ' phone-error' : '' }}"
                       @if ($errors->has('phone')) aria-invalid="true" @endif>
            </x-admin.form-field>
            <x-admin.form-field label="Negara" for="country_id">
                <select id="country_id" name="country_id" class="admin-input"
                        @if ($errors->has('country_id')) aria-invalid="true" aria-describedby="country_id-error" @endif>
                    @foreach ($countries as $country)
                        <option value="{{ $country->id }}" @selected((int) old('country_id', $defaultCountryId) === $country->id)>{{ $country->name }}</option>
                    @endforeach
                </select>
            </x-admin.form-field>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">Tambah member dan kirim email</button>
            <a href="{{ route('admin.members.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>
</x-layouts.admin>
