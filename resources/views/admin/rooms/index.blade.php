@php
    use App\Http\Admin\Controllers\RoomController;
    use App\Support\Money;
@endphp

{{-- Kamar hotel aktif (matriks fitur E-11). --}}
<x-layouts.admin title="Kamar">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">
            Urutan di sini sama dengan urutan kamar di situs hotel. Kamar nonaktif tidak tampil di situs dan tidak bisa dipesan.
        </p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.room-types.index') }}" class="admin-btn-secondary">Tipe kamar</a>
            <a href="{{ route('admin.rooms.create') }}" class="admin-btn">Tambah kamar</a>
        </div>
    </div>

    @if ($rooms->isEmpty())
        <x-admin.empty class="mt-4">Belum ada kamar di hotel ini.</x-admin.empty>
    @else
        <x-admin.table caption="Daftar kamar" class="mt-4">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Urutan</th>
                    <th scope="col" class="px-3 py-3">Kamar</th>
                    <th scope="col" class="px-3 py-3">Tamu dan kasur</th>
                    <th scope="col" class="px-3 py-3 text-right">Harga normal</th>
                    <th scope="col" class="px-3 py-3">Termasuk</th>
                    <th scope="col" class="px-3 py-3 text-right">Gambar</th>
                    <th scope="col" class="px-3 py-3"><span class="sr-only">Tindakan</span></th>
                </tr>
            </x-slot:head>

            @foreach ($rooms as $room)
                @php
                    $features = array_keys(array_filter([
                        'Sarapan' => $room->includes_breakfast,
                        'Wifi' => $room->has_wifi,
                        'Extrabed' => $room->allows_extrabed,
                        'Boleh merokok' => $room->is_smoking,
                    ]));
                @endphp
                <tr @class(['hover:bg-slate-50', 'bg-slate-50 text-slate-500' => ! $room->is_active])>
                    <td class="px-3 py-3">
                        <x-admin.move-buttons :action="route('admin.rooms.move', ['room' => $room->id])" :label="$room->name"
                                              :first="$loop->first" :last="$loop->last" />
                    </td>
                    <td class="min-w-48 px-3 py-3">
                        <a href="{{ route('admin.rooms.edit', ['room' => $room->id]) }}" class="admin-link">{{ $room->name }}</a>
                        <div class="text-xs text-slate-500">{{ $room->roomType->name }}</div>
                        @unless ($room->is_active)
                            <x-admin.badge class="mt-1">Nonaktif</x-admin.badge>
                        @endunless
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        {{ $room->capacity }} tamu · {{ RoomController::BED_TYPES[$room->bed_type->value] ?? ucfirst($room->bed_type->value) }}
                    </td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">{{ Money::rupiah($room->base_price) }}</td>
                    <td class="px-3 py-3 text-xs">{{ $features === [] ? '—' : implode(' · ', $features) }}</td>
                    <td class="px-3 py-3 text-right">{{ $room->media_count }}</td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">
                        <a href="{{ route('admin.rates.index', ['room' => $room->id]) }}" class="admin-link">Harga &amp; jatah<span class="sr-only"> {{ $room->name }}</span></a>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-layouts.admin>
