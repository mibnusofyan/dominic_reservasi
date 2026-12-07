@php
    $createErrors = $errors->getBag('create');
@endphp

{{-- Tipe kamar hotel aktif (matriks fitur E-12). --}}
<x-layouts.admin title="Tipe kamar">
    <a href="{{ route('admin.rooms.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Daftar kamar</a>

    <x-admin.card title="Tambah tipe kamar" class="mt-4">
        <form id="type-create" method="POST" action="{{ route('admin.room-types.store') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <input type="hidden" name="form" value="create">
            <div class="min-w-64 flex-1">
                <label for="new-type" class="block text-xs font-medium text-slate-600">Nama tipe</label>
                <input id="new-type" name="name" type="text" maxlength="50" required class="admin-input mt-1"
                       value="{{ old('form') === 'create' ? old('name') : '' }}"
                       @if ($createErrors->has('name')) aria-invalid="true" aria-describedby="new-type-error" @endif>
            </div>
            <button type="submit" class="admin-btn">Tambah</button>
        </form>
        @if ($createErrors->has('name'))
            <p id="new-type-error" class="mt-2 text-sm text-red-700">{{ $createErrors->first('name') }}</p>
        @endif
        <p class="mt-2 text-xs text-slate-500">Nama tipe tampil di halaman kamar situs hotel dan di filter daftar booking.</p>
    </x-admin.card>

    @if ($types->isEmpty())
        <x-admin.empty class="mt-4">Belum ada tipe kamar di hotel ini.</x-admin.empty>
    @else
        <x-admin.table caption="Tipe kamar" class="mt-4">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Urutan</th>
                    <th scope="col" class="px-3 py-3">Nama</th>
                    <th scope="col" class="px-3 py-3">Kamar</th>
                    <th scope="col" class="px-3 py-3"><span class="sr-only">Hapus</span></th>
                </tr>
            </x-slot:head>

            @foreach ($types as $type)
                @php
                    $bag = $errors->getBag('type-'.$type->id);
                    $mine = old('form') === 'type-'.$type->id;
                @endphp
                <tr>
                    <td class="px-3 py-3 whitespace-nowrap">
                        <x-admin.move-buttons :action="route('admin.room-types.move', ['roomType' => $type->id])" :label="$type->name"
                                              :first="$loop->first" :last="$loop->last" />
                    </td>
                    <td class="min-w-64 px-3 py-3">
                        <form method="POST" action="{{ route('admin.room-types.update', ['roomType' => $type->id]) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="form" value="type-{{ $type->id }}">
                            <label for="type-{{ $type->id }}" class="sr-only">Nama tipe {{ $type->name }}</label>
                            <input id="type-{{ $type->id }}" name="name" type="text" maxlength="50" required class="admin-input max-w-72"
                                   value="{{ $mine ? old('name') : $type->name }}"
                                   @if ($bag->has('name')) aria-invalid="true" aria-describedby="type-{{ $type->id }}-error" @endif>
                            <button type="submit" class="admin-btn-secondary">Simpan</button>
                        </form>
                        @if ($bag->has('name'))
                            <p id="type-{{ $type->id }}-error" class="mt-1 text-sm text-red-700">{{ $bag->first('name') }}</p>
                        @endif
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap text-slate-700">
                        {{ $type->rooms_count }} kamar
                        @if ($type->all_rooms_count > $type->rooms_count)
                            <div class="text-xs text-slate-500">dan {{ $type->all_rooms_count - $type->rooms_count }} kamar yang sudah dihapus</div>
                        @endif
                    </td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">
                        @if ($type->all_rooms_count === 0)
                            <details>
                                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus<span class="sr-only"> tipe {{ $type->name }}</span></summary>
                                <form method="POST" action="{{ route('admin.room-types.destroy', ['roomType' => $type->id]) }}" class="mt-2">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="admin-btn-danger">Ya, hapus tipe {{ $type->name }}</button>
                                </form>
                            </details>
                        @else
                            <span class="text-xs text-slate-500">Dipakai kamar</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-layouts.admin>
