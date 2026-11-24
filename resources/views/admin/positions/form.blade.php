@php
    use App\Domain\Staff\Permissions;
    use App\Http\Admin\Controllers\PositionController;

    $editing = $position->exists;
    // Setelah validasi gagal, kotak centang mengikuti isian yang dikirim, termasuk yang tidak dicentang.
    $selected = session()->hasOldInput()
        ? array_map(strval(...), (array) old('permissions', []))
        : ($editing ? $position->permissions->pluck('name')->all() : []);
    $permissionError = $errors->first('permissions') ?: $errors->first('permissions.*');
@endphp

{{-- Tambah atau ubah posisi staf beserta hak per modulnya (matriks fitur E-21). --}}
<x-layouts.admin :title="$editing ? 'Posisi '.$position->name : 'Tambah posisi'">
    <a href="{{ route('admin.positions.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Posisi</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $editing ? $position->name : 'Posisi baru' }}</h2>

    <form id="position-form" method="POST" novalidate
          action="{{ $editing ? route('admin.positions.update', ['position' => $position->id]) : route('admin.positions.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.form-field label="Nama posisi" for="name" hint="Misalnya Resepsionis atau Pemasaran." class="sm:max-w-md">
            <input id="name" name="name" type="text" maxlength="{{ PositionController::MAX_NAME }}" required autocomplete="off" class="admin-input"
                   value="{{ old('name', $position->name) }}" aria-describedby="{{ trim('name-hint '.($errors->has('name') ? 'name-error' : '')) }}"
                   @if ($errors->has('name')) aria-invalid="true" @endif>
        </x-admin.form-field>

        <fieldset aria-describedby="permissions-hint{{ $permissionError !== '' ? ' permissions-error' : '' }}">
            <legend class="text-sm font-medium text-slate-800">Hak per modul</legend>
            <p id="permissions-hint" class="mt-1 text-xs text-slate-500">
                Staf dengan posisi ini hanya melihat modul yang dicentang. Tanpa hak sama sekali, staf hanya bisa membuka dashboard.
                Pengaturan staf, posisi, dan aturan untuk seluruh grup selalu khusus super admin.
            </p>
            <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                @foreach (Permissions::MODULES as $permission => $label)
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, $selected, true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @if ($permissionError !== '')
                <p id="permissions-error" class="mt-1 text-sm text-red-700">{{ $permissionError }}</p>
            @endif
        </fieldset>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan posisi' : 'Tambah posisi' }}</button>
            <a href="{{ route('admin.positions.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card title="Staf dengan posisi ini" id="staf" class="mt-4">
            @if ($staff->isEmpty())
                <p>Belum ada staf dengan posisi ini.</p>
            @else
                <ul class="space-y-1">
                    @foreach ($staff as $member)
                        <li>
                            <a href="{{ route('admin.staff.edit', ['staff' => $member->id]) }}" class="admin-link">{{ $member->fullName() }}</a>
                            @unless ($member->is_active)
                                <x-admin.badge class="ml-1">Nonaktif</x-admin.badge>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>

        <x-admin.card title="Hapus posisi" class="mt-4">
            @if ($staff->isNotEmpty())
                <p>Posisi yang masih dipakai staf tidak bisa dihapus. Pindahkan stafnya ke posisi lain dulu.</p>
            @else
                <p>Posisi yang dihapus tidak bisa dikembalikan.</p>
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus posisi ini</summary>
                    <form id="position-delete" method="POST" action="{{ route('admin.positions.destroy', ['position' => $position->id]) }}" class="mt-2">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="admin-btn-danger">Ya, hapus posisi {{ $position->name }}</button>
                    </form>
                </details>
            @endif
        </x-admin.card>

        <x-admin.history :entries="$history" class="mt-4" empty="Belum ada perubahan yang tercatat untuk posisi ini." />
    @endif
</x-layouts.admin>
