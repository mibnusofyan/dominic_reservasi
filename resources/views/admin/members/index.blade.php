@php
    use App\Http\Admin\Filters\MemberFilter;
@endphp

{{-- Daftar member: tamu hotel aktif, atau semua member bagi super admin (matriks fitur E-19). --}}
<x-layouts.admin title="Member">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-slate-600">
            @if ($filter->all)
                Semua member dari semua hotel. Hanya super admin yang bisa melihat daftar ini.
            @else
                Tamu yang pernah booking di {{ $adminActiveHotel?->name }}, apa pun status booking-nya, dan member yang ditambahkan staf hotel ini.
            @endif
        </p>
        <a href="{{ route('admin.members.create') }}" class="admin-btn">Tambah member</a>
    </div>

    <x-admin.filters :action="route('admin.members.index')" :active="$filter->isActive()" class="mt-4">
        <x-admin.filter-field label="Kata kunci" for="q" class="sm:col-span-2">
            <input id="q" name="q" type="search" value="{{ $filter->keyword }}" maxlength="{{ MemberFilter::MAX_KEYWORD }}"
                   placeholder="Nama, email, atau telepon" class="admin-input">
        </x-admin.filter-field>

        @if ($canSeeAll)
            <x-admin.filter-field label="Tampilkan" for="scope">
                <select id="scope" name="scope" class="admin-input">
                    <option value="">Tamu hotel ini</option>
                    <option value="all" @selected($filter->all)>Semua member</option>
                </select>
            </x-admin.filter-field>
        @endif
    </x-admin.filters>

    <p class="mt-5 text-sm text-slate-600" role="status">
        {{ number_format($members->total(), 0, ',', '.') }} member{{ $filter->keyword !== '' ? ' cocok dengan pencarian' : '' }}
    </p>

    @if ($members->isEmpty())
        <x-admin.empty class="mt-3">
            @if ($filter->keyword !== '')
                Tidak ada member yang cocok dengan pencarian ini.
            @elseif ($filter->all)
                Belum ada member.
            @else
                Belum ada tamu yang booking di hotel ini.
            @endif
        </x-admin.empty>
    @else
        <x-admin.table caption="Daftar member" class="mt-3">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Member</th>
                    <th scope="col" class="px-3 py-3">Telepon</th>
                    <th scope="col" class="px-3 py-3">Cara masuk</th>
                    <th scope="col" class="px-3 py-3 text-right">Booking di hotel ini</th>
                    <th scope="col" class="px-3 py-3">Terdaftar</th>
                </tr>
            </x-slot:head>

            @foreach ($members as $member)
                @php($google = $member->socialAccounts->contains('provider', 'google'))
                <tr class="hover:bg-slate-50">
                    <td class="min-w-48 px-3 py-3">
                        <a href="{{ route('admin.members.show', ['member' => $member->id]) }}" class="admin-link font-medium">{{ $member->displayName() }}</a>
                        <div class="text-xs text-slate-500">{{ $member->email ?? 'Tanpa email' }}</div>
                        @if ($member->email !== null && $member->email_verified_at === null)
                            <x-admin.badge tone="amber" class="mt-1">Email belum terverifikasi</x-admin.badge>
                        @endif
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $member->phone ?? '—' }}</td>
                    <td class="px-3 py-3">
                        <div class="flex flex-wrap gap-1">
                            @if ($member->hasPassword())
                                <x-admin.badge>Password</x-admin.badge>
                            @endif
                            @if ($google)
                                <x-admin.badge>Google</x-admin.badge>
                            @endif
                            @if (! $member->hasPassword() && ! $google)
                                <x-admin.badge tone="amber">Belum bisa masuk</x-admin.badge>
                            @endif
                        </div>
                    </td>
                    <td class="px-3 py-3 text-right">{{ number_format((int) $member->hotel_bookings_count, 0, ',', '.') }}</td>
                    <td class="px-3 py-3 whitespace-nowrap text-slate-600">{{ ($member->joined_at ?? $member->created_at)?->translatedFormat('j M Y') }}</td>
                </tr>
            @endforeach
        </x-admin.table>

        <div class="mt-4">{{ $members->links() }}</div>
    @endif
</x-layouts.admin>
