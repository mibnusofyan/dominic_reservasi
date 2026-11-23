@php
    use App\Domain\Staff\Permissions;
@endphp

{{-- Posisi staf dan hak per modulnya (matriks fitur E-21), hanya untuk super admin. --}}
<x-layouts.admin title="Posisi">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-slate-600">
            Posisi menentukan modul panel admin yang bisa dibuka staf, di hotel yang ditugaskan kepadanya. Super admin bukan posisi:
            ia membuka semua modul di semua hotel, dan diatur di halaman Staf.
        </p>
        <a href="{{ route('admin.positions.create') }}" class="admin-btn">Tambah posisi</a>
    </div>

    @if ($positions->isEmpty())
        <x-admin.empty class="mt-4">Belum ada posisi.</x-admin.empty>
    @else
        <x-admin.table caption="Posisi" class="mt-4">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Posisi</th>
                    <th scope="col" class="px-3 py-3">Hak</th>
                    <th scope="col" class="px-3 py-3 text-right">Staf</th>
                </tr>
            </x-slot:head>

            @foreach ($positions as $position)
                @php($labels = array_values(array_intersect_key(Permissions::MODULES, array_flip($position->permissions->pluck('name')->all()))))
                <tr class="hover:bg-slate-50" id="posisi-{{ $position->id }}">
                    <td class="min-w-40 px-3 py-3">
                        <a href="{{ route('admin.positions.edit', ['position' => $position->id]) }}" class="admin-link font-medium">{{ $position->name }}</a>
                    </td>
                    <td class="px-3 py-3">{{ $labels === [] ? 'Tanpa hak' : implode(', ', $labels) }}</td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">{{ $staffCounts[$position->id] ?? 0 }}</td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-layouts.admin>
