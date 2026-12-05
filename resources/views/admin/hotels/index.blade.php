{{-- Daftar hotel grup (matriks fitur E-22), hanya untuk super admin. --}}
<x-layouts.admin title="Hotel">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-slate-600">
            Data, gambar, domain, dan status setiap hotel. Hotel nonaktif tidak tampil untuk tamu: situsnya tidak bisa dibuka dan
            kartunya hilang dari beranda grup. Hotel tidak dihapus, karena booking dan datanya tetap merujuk hotel itu.
        </p>
        <a href="{{ route('admin.hotels.create') }}" class="admin-btn">Tambah hotel</a>
    </div>

    <x-admin.table caption="Hotel" class="mt-4">
        <x-slot:head>
            <tr>
                <th scope="col" class="px-3 py-3">Kode</th>
                <th scope="col" class="px-3 py-3">Hotel</th>
                <th scope="col" class="px-3 py-3">Domain utama</th>
                <th scope="col" class="px-3 py-3 text-right">Kamar</th>
                <th scope="col" class="px-3 py-3">Status</th>
            </tr>
        </x-slot:head>

        @foreach ($hotels as $hotel)
            @php($primary = $hotel->domains->firstWhere('is_primary', true))
            <tr class="hover:bg-slate-50" id="hotel-{{ $hotel->id }}">
                <td class="px-3 py-3 font-mono whitespace-nowrap">{{ $hotel->code }}</td>
                <td class="min-w-48 px-3 py-3">
                    <a href="{{ route('admin.hotels.edit', ['hotel' => $hotel->id]) }}" class="admin-link font-medium">{{ $hotel->name }}</a>
                </td>
                <td class="px-3 py-3">
                    @if ($primary !== null)
                        <span class="break-all">{{ $primary->host }}</span>
                        @if ($hotel->domains->count() > 1)
                            <div class="text-xs text-slate-500">dan {{ $hotel->domains->count() - 1 }} domain lain</div>
                        @endif
                    @else
                        <span class="font-medium text-warning">Belum ada domain</span>
                    @endif
                </td>
                <td class="px-3 py-3 text-right whitespace-nowrap">{{ number_format((int) $hotel->rooms_count, 0, ',', '.') }}</td>
                <td class="px-3 py-3">
                    @if ($hotel->is_active)
                        <x-admin.badge tone="green">Aktif</x-admin.badge>
                    @else
                        <x-admin.badge>Nonaktif</x-admin.badge>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.table>
</x-layouts.admin>
