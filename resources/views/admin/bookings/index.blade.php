@php
    use App\Domain\Booking\BookingStatus;
    use App\Http\Admin\Filters\BookingFilter;
    use App\Http\Admin\StatusBadge;
    use App\Support\Money;
@endphp

{{-- Daftar booking hotel aktif (matriks fitur E-05). --}}
<x-layouts.admin title="Booking">
    <x-admin.filters :action="route('admin.bookings.index')" :active="$filter->isActive()">
        <x-admin.filter-field label="Kata kunci" for="q" class="sm:col-span-2">
            <input id="q" name="q" type="search" value="{{ $filter->keyword }}" maxlength="{{ BookingFilter::MAX_KEYWORD }}"
                   placeholder="Kode, nama, email, atau telepon tamu" class="admin-input">
        </x-admin.filter-field>

        <x-admin.filter-field label="Status" for="status">
            <select id="status" name="status" class="admin-input">
                <option value="">Semua status</option>
                @foreach (BookingStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected($filter->status === $status)>{{ StatusBadge::booking($status)[0] }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Tipe kamar" for="room_type">
            <select id="room_type" name="room_type" class="admin-input">
                <option value="">Semua tipe kamar</option>
                @foreach ($roomTypes as $type)
                    <option value="{{ $type->id }}" @selected($filter->roomTypeId === $type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Saring tanggal" for="date">
            <select id="date" name="date" class="admin-input">
                @foreach (BookingFilter::DATE_FIELDS as $value => $label)
                    <option value="{{ $value }}" @selected($filter->dateField === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Dari tanggal" for="from">
            <input id="from" name="from" type="date" value="{{ $filter->from?->toDateString() }}" class="admin-input">
        </x-admin.filter-field>

        <x-admin.filter-field label="Sampai tanggal" for="to">
            <input id="to" name="to" type="date" value="{{ $filter->to?->toDateString() }}" class="admin-input">
        </x-admin.filter-field>
    </x-admin.filters>

    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600" role="status">
            {{ number_format($bookings->total(), 0, ',', '.') }} booking{{ $filter->isActive() ? ' cocok dengan filter' : '' }}
        </p>
        @if ($bookings->total() > 0)
            {{-- Ekspor mengikuti filter yang sedang dipakai, dan memuat semua baris, bukan hanya halaman ini (E-06). --}}
            <a href="{{ route('admin.bookings.export', \Illuminate\Support\Arr::except(request()->query(), ['page'])) }}" class="admin-btn-secondary">Ekspor Excel</a>
        @endif
    </div>

    @if ($bookings->isEmpty())
        <x-admin.empty class="mt-3">
            {{ $filter->isActive() ? 'Tidak ada booking yang cocok dengan filter ini.' : 'Belum ada booking di hotel ini.' }}
        </x-admin.empty>
    @else
        <x-admin.table caption="Daftar booking" class="mt-3">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Kode</th>
                    <th scope="col" class="px-3 py-3">Tamu</th>
                    <th scope="col" class="px-3 py-3">Kamar</th>
                    <th scope="col" class="px-3 py-3">Menginap</th>
                    <th scope="col" class="px-3 py-3">Status</th>
                    <th scope="col" class="px-3 py-3 text-right">Total</th>
                    <th scope="col" class="px-3 py-3">Dibuat</th>
                </tr>
            </x-slot:head>

            @foreach ($bookings as $booking)
                @php($nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date))
                <tr class="hover:bg-slate-50">
                    <td class="px-3 py-3 font-mono whitespace-nowrap">
                        <a href="{{ route('admin.bookings.show', ['code' => $booking->code]) }}" class="admin-link">{{ $booking->code }}</a>
                    </td>
                    <td class="min-w-40 px-3 py-3">
                        <div class="font-medium text-slate-900">{{ $booking->guest_name }}</div>
                        <div class="text-xs whitespace-nowrap text-slate-500">{{ $booking->guest_phone ?? $booking->guest_email }}</div>
                    </td>
                    <td class="px-3 py-3">
                        @foreach ($booking->rooms as $line)
                            <div>{{ $line->room_name }} × {{ $line->quantity }}</div>
                        @endforeach
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        {{ $booking->check_in_date->translatedFormat('j M Y') }} – {{ $booking->check_out_date->translatedFormat('j M Y') }}
                        <div class="text-xs text-slate-500">{{ $nights }} malam · {{ $booking->guest_count }} tamu</div>
                    </td>
                    <td class="px-3 py-3"><x-admin.booking-status :status="$booking->status" /></td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</td>
                    <td class="px-3 py-3 whitespace-nowrap text-slate-600">
                        {{ $booking->created_at?->translatedFormat('j M Y') }}
                        <div class="text-xs text-slate-500">{{ $booking->created_at?->format('H:i') }}</div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>

        <div class="mt-4">{{ $bookings->links() }}</div>
    @endif
</x-layouts.admin>
