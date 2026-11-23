@php
    use App\Domain\Staff\Staff;
    use App\Http\Admin\Controllers\StaffController;

    $editing = $staff->exists;
    $wasSuper = $editing && $staff->roles->contains('name', Staff::SUPER_ADMIN);
    // Setelah validasi gagal, pilihan dan kotak centang mengikuti isian yang dikirim, termasuk yang tidak dicentang. Di akun
    // sendiri, status super admin dan aktif selalu terkunci.
    $fromOld = session()->hasOldInput();
    $super = $isMe || ($fromOld ? (bool) old('super_admin') : $wasSuper);
    $active = $isMe || ($fromOld ? (bool) old('is_active') : (bool) $staff->is_active);
    $positionId = $fromOld ? (string) old('position') : (string) ($editing ? $staff->roles->firstWhere('name', '!=', Staff::SUPER_ADMIN)?->id : '');
    $hotelIds = $fromOld ? array_map(intval(...), (array) old('hotels', [])) : ($editing ? $staff->hotels->pluck('id')->all() : []);
    $hotelError = $errors->first('hotels') ?: $errors->first('hotels.*');
    $describedBy = fn (string $field): string => trim($field.'-hint '.($errors->has($field) ? $field.'-error' : ''));
@endphp

{{-- Tambah atau ubah akun staf, kirim tautan password, dan jejak perubahannya (matriks fitur E-21). Password staf tidak pernah
     ditetapkan atau ditampilkan di sini (E-02). --}}
<x-layouts.admin :title="$editing ? 'Staf '.$staff->fullName() : 'Tambah staf'">
    <a href="{{ route('admin.staff.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Staf</a>
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h2 class="text-lg font-semibold text-slate-900">
            {{ $editing ? $staff->fullName() : 'Staf baru' }}
            @if ($isMe)
                <span class="font-normal text-slate-500">(Anda)</span>
            @endif
        </h2>
        @if ($wasSuper)
            <x-admin.badge>Super admin</x-admin.badge>
        @endif
        @if ($editing && ! $staff->is_active)
            <x-admin.badge>Nonaktif</x-admin.badge>
        @endif
    </div>

    <form id="staff-form" method="POST" novalidate
          action="{{ $editing ? route('admin.staff.update', ['staff' => $staff->id]) : route('admin.staff.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Nama depan" for="first_name">
                <input id="first_name" name="first_name" type="text" maxlength="{{ StaffController::MAX_NAME }}" required autocomplete="off"
                       class="admin-input" value="{{ old('first_name', $staff->first_name) }}"
                       @if ($errors->has('first_name')) aria-invalid="true" aria-describedby="first_name-error" @endif>
            </x-admin.form-field>
            <x-admin.form-field label="Nama belakang" for="last_name" hint="Tidak wajib.">
                <input id="last_name" name="last_name" type="text" maxlength="{{ StaffController::MAX_NAME }}" autocomplete="off"
                       class="admin-input" value="{{ old('last_name', $staff->last_name) }}" aria-describedby="{{ $describedBy('last_name') }}"
                       @if ($errors->has('last_name')) aria-invalid="true" @endif>
            </x-admin.form-field>
        </div>

        <x-admin.form-field label="Email" for="email"
                            :hint="$editing ? 'Dipakai untuk masuk. Bila diganti, staf masuk dengan email yang baru.' : 'Dipakai untuk masuk. Tautan untuk membuat password dikirim ke email ini.'">
            <input id="email" name="email" type="email" maxlength="150" required autocomplete="off" class="admin-input sm:max-w-md"
                   value="{{ old('email', $staff->email) }}" aria-describedby="{{ $describedBy('email') }}"
                   @if ($errors->has('email')) aria-invalid="true" @endif>
        </x-admin.form-field>

        <div class="space-y-5 border-t border-slate-200 pt-5">
            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="super_admin" value="1" class="mt-0.5" @checked($super) @disabled($isMe)
                           @if ($errors->has('super_admin')) aria-invalid="true" aria-describedby="super_admin-error" @endif>
                    <span>
                        Super admin
                        <span class="block text-xs text-slate-500">
                            Membuka semua hotel dengan semua hak, termasuk mengatur staf, posisi, dan aturan yang berlaku untuk seluruh grup.
                            @if ($isMe)
                                Anda tidak bisa mencabut status super admin Anda sendiri.
                            @endif
                        </span>
                    </span>
                </label>
                @if ($isMe)
                    <input type="hidden" name="super_admin" value="1">
                @endif
                @error('super_admin')
                    <p id="super_admin-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <x-admin.form-field label="Posisi" for="position"
                                :hint="$positions->isEmpty() ? 'Belum ada posisi. Buat posisi dulu di halaman Posisi.' : 'Menentukan modul yang bisa dibuka. Tidak wajib untuk super admin.'">
                <select id="position" name="position" class="admin-input sm:max-w-md" aria-describedby="{{ $describedBy('position') }}"
                        @if ($errors->has('position')) aria-invalid="true" @endif>
                    <option value="">Tanpa posisi</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected($positionId === (string) $position->id)>{{ $position->name }}</option>
                    @endforeach
                </select>
            </x-admin.form-field>

            <fieldset aria-describedby="hotels-hint{{ $hotelError !== '' ? ' hotels-error' : '' }}">
                <legend class="text-sm font-medium text-slate-800">Hotel</legend>
                <p id="hotels-hint" class="mt-1 text-xs text-slate-500">
                    Hotel yang datanya bisa dibuka staf ini. Tidak wajib untuk super admin, yang membuka semua hotel.
                </p>
                <div class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                    @foreach ($hotels as $hotel)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="hotels[]" value="{{ $hotel->id }}" @checked(in_array($hotel->id, $hotelIds, true))>
                            {{ $hotel->name }}
                            @unless ($hotel->is_active)
                                <span class="text-xs text-slate-500">(nonaktif)</span>
                            @endunless
                        </label>
                    @endforeach
                </div>
                @if ($hotelError !== '')
                    <p id="hotels-error" class="mt-1 text-sm text-red-700">{{ $hotelError }}</p>
                @endif
            </fieldset>
        </div>

        <div class="border-t border-slate-200 pt-5">
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" class="mt-0.5" @checked($active) @disabled($isMe)
                       @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="is_active-error" @endif>
                <span>
                    Aktif
                    <span class="block text-xs text-slate-500">
                        Staf nonaktif tidak bisa masuk, dan yang sedang masuk langsung keluar.
                        @if ($isMe)
                            Anda tidak bisa menonaktifkan akun Anda sendiri.
                        @endif
                    </span>
                </span>
            </label>
            @if ($isMe)
                <input type="hidden" name="is_active" value="1">
            @endif
            @error('is_active')
                <p id="is_active-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan staf' : 'Tambah staf' }}</button>
            <a href="{{ route('admin.staff.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card title="Password" id="password" class="mt-4">
            <p>
                @if ($staff->hasPassword())
                    Staf ini sudah membuat password.
                    {{ $staff->last_login_at !== null ? 'Terakhir masuk '.$staff->last_login_at->translatedFormat('j F Y, H:i').'.' : 'Belum pernah masuk.' }}
                @else
                    Staf ini belum membuat password, jadi belum bisa masuk.
                @endif
            </p>
            @if ($staff->is_active)
                <p class="mt-2">
                    Kirim email berisi tautan untuk {{ $staff->hasPassword() ? 'mengganti' : 'membuat' }} password ke
                    <strong class="font-medium text-slate-900">{{ $staff->email }}</strong>. Tautan berlaku
                    {{ config('auth.passwords.staff.expire') }} menit dan hanya bisa dipakai satu kali. Super admin tidak pernah melihat atau
                    menetapkan password staf.
                </p>
                <form id="password-link" method="POST" action="{{ route('admin.staff.password-link', ['staff' => $staff->id]) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="admin-btn-secondary">Kirim tautan atur password</button>
                </form>
            @else
                <p class="mt-2">Akun nonaktif tidak bisa mengatur password. Aktifkan dulu akunnya untuk mengirim tautan.</p>
            @endif
        </x-admin.card>

        <x-admin.card title="Riwayat akun" class="mt-4">
            @if ($history === null || $history->isEmpty())
                <p>Belum ada perubahan yang tercatat untuk akun ini.</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($history as $entry)
                        @php($changes = $entry->getProperty('changes'))
                        <li class="py-2 first:pt-0">
                            <div class="text-slate-900">{{ $entry->description }}</div>
                            @if (is_array($changes) && $changes !== [])
                                <ul class="mt-1 list-disc pl-5 text-slate-700">
                                    @foreach ($changes as $change)
                                        <li>{{ $change }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="mt-0.5 text-xs text-slate-500">
                                {{ $entry->created_at?->translatedFormat('j F Y, H:i') }}
                                · {{ $entry->causer instanceof Staff ? $entry->causer->fullName() : 'Staf' }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>
    @endif
</x-layouts.admin>
