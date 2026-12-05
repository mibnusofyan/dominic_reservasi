@php
    use App\Domain\Staff\Staff;

    $withoutPassword = $staff->filter(fn (Staff $member): bool => $member->is_active && ! $member->hasPassword())->count();
@endphp

{{-- Akun staf panel admin (matriks fitur E-21), hanya untuk super admin. --}}
<x-layouts.admin title="Staf">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-slate-600">
            Staf masuk ke panel admin dengan email dan password yang mereka buat sendiri lewat tautan di email; super admin tidak
            pernah menetapkan password staf. Posisi menentukan modul yang bisa dibuka, dan hotel menentukan data hotel mana yang
            terlihat. Super admin membuka semua hotel dengan semua hak. Staf tidak dihapus, hanya dinonaktifkan.
        </p>
        <a href="{{ route('admin.staff.create') }}" class="admin-btn">Tambah staf</a>
    </div>

    @if ($withoutPassword > 0)
        <p role="status" class="mt-4 rounded-lg border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-ink">
            {{ $withoutPassword }} staf aktif belum membuat password, jadi belum bisa masuk. Buka stafnya, lalu kirim tautan untuk
            mengatur password.
        </p>
    @endif

    <x-admin.table caption="Staf" class="mt-4">
        <x-slot:head>
            <tr>
                <th scope="col" class="px-3 py-3">Nama</th>
                <th scope="col" class="px-3 py-3">Posisi</th>
                <th scope="col" class="px-3 py-3">Hotel</th>
                <th scope="col" class="px-3 py-3">Password</th>
                <th scope="col" class="px-3 py-3">Status</th>
            </tr>
        </x-slot:head>

        @foreach ($staff as $member)
            @php
                $super = $member->roles->contains('name', Staff::SUPER_ADMIN);
                $position = $member->roles->firstWhere('name', '!=', Staff::SUPER_ADMIN);
            @endphp
            <tr class="hover:bg-slate-50" id="staf-{{ $member->id }}">
                <td class="min-w-48 px-3 py-3">
                    <a href="{{ route('admin.staff.edit', ['staff' => $member->id]) }}" class="admin-link font-medium">{{ $member->fullName() }}</a>
                    @if ($member->is($me))
                        <span class="text-slate-500">(Anda)</span>
                    @endif
                    <div class="text-xs text-slate-500">{{ $member->email }}</div>
                </td>
                <td class="px-3 py-3">
                    @if ($super)
                        <x-admin.badge>Super admin</x-admin.badge>
                    @endif
                    {{ $position?->name ?? ($super ? '' : '—') }}
                </td>
                <td class="px-3 py-3">
                    @if ($super)
                        Semua hotel
                    @elseif ($member->hotels->isEmpty())
                        <span class="font-medium text-warning">Belum ada hotel</span>
                    @else
                        {{ $member->hotels->sortBy('id')->pluck('name')->implode(', ') }}
                    @endif
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                    @if ($member->hasPassword())
                        Sudah dibuat
                    @else
                        <x-admin.badge tone="amber">Belum dibuat</x-admin.badge>
                    @endif
                </td>
                <td class="px-3 py-3">
                    @if ($member->is_active)
                        <x-admin.badge tone="green">Aktif</x-admin.badge>
                    @else
                        <x-admin.badge>Nonaktif</x-admin.badge>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.table>
</x-layouts.admin>
