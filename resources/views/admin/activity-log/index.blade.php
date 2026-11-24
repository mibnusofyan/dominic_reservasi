@php
    use App\Domain\Booking\BookingHistory;
    use App\Domain\Inventory\ExtrabedRateSheet;
    use App\Domain\Inventory\RoomRateSheet;
    use App\Http\Admin\ActivityEntry;
@endphp

{{-- Semua jejak perubahan dalam satu daftar, hanya untuk super admin (matriks fitur E-26). --}}
<x-layouts.admin title="Log aktivitas">
    <p class="max-w-3xl text-sm text-slate-600">
        Semua perubahan yang dicatat sistem, terbaru lebih dulu: oleh staf di panel admin, oleh tamu saat booking, dan oleh
        sistem pembayaran. Data milik satu hotel hanya tertaut bila hotel itu sedang menjadi hotel aktif Anda.
    </p>

    <x-admin.filters :action="route('admin.activity-log.index')" :active="$filter->isActive()" class="mt-4">
        <x-admin.filter-field label="Bagian" for="area">
            <select id="area" name="area" class="admin-input">
                <option value="">Semua bagian</option>
                @foreach (ActivityEntry::AREAS as $value => $label)
                    <option value="{{ $value }}" @selected($filter->area === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Hotel" for="hotel">
            <select id="hotel" name="hotel" class="admin-input">
                <option value="">Semua hotel</option>
                @foreach ($hotels as $id => $name)
                    <option value="{{ $id }}" @selected($filter->hotelId === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Staf" for="staff">
            <select id="staff" name="staff" class="admin-input">
                <option value="">Semua pelaku</option>
                @foreach ($staffOptions as $person)
                    <option value="{{ $person->id }}" @selected($filter->staffId === $person->id)>{{ $person->fullName() }}{{ $person->is_active ? '' : ' (nonaktif)' }}</option>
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

    <p class="mt-5 text-sm text-slate-600" role="status">
        {{ number_format($entries->total(), 0, ',', '.') }} catatan{{ $filter->isActive() ? ' cocok dengan filter' : '' }}
    </p>

    @if ($entries->isEmpty())
        <x-admin.empty class="mt-3">
            {{ $filter->isActive() ? 'Tidak ada catatan yang cocok dengan filter ini.' : 'Belum ada perubahan yang tercatat.' }}
        </x-admin.empty>
    @else
        <x-admin.table caption="Log aktivitas" class="mt-3">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Waktu</th>
                    <th scope="col" class="px-3 py-3">Pelaku</th>
                    <th scope="col" class="px-3 py-3">Bagian</th>
                    <th scope="col" class="px-3 py-3">Hotel</th>
                    <th scope="col" class="px-3 py-3">Perubahan</th>
                </tr>
            </x-slot:head>

            @foreach ($entries as $entry)
                @php
                    $hotelId = ActivityEntry::hotelId($entry);
                    $name = ActivityEntry::name($entry);
                    $url = ActivityEntry::url($entry, $activeHotelId);
                    $changes = ActivityEntry::changes($entry);
                @endphp
                <tr id="catatan-{{ $entry->id }}" class="hover:bg-slate-50">
                    <td class="px-3 py-3 whitespace-nowrap text-slate-600">
                        {{ $entry->created_at?->translatedFormat('j M Y') }}
                        <div class="text-xs text-slate-500">{{ $entry->created_at?->format('H:i') }}</div>
                    </td>
                    <td class="min-w-36 px-3 py-3">{{ ActivityEntry::actor($entry) }}</td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ ActivityEntry::area($entry) }}</td>
                    <td class="min-w-32 px-3 py-3">{{ $hotelId === null ? 'Seluruh grup' : ($hotels[$hotelId] ?? 'Hotel #'.$hotelId) }}</td>
                    <td class="min-w-72 px-3 py-3">
                        <div class="text-slate-900">
                            {{ $entry->description }}{{ $name !== null ? ':' : '' }}
                            @if ($name !== null && $url !== null)
                                <a href="{{ $url }}" class="admin-link">{{ $name }}</a>
                            @elseif ($name !== null)
                                {{ $name }}
                            @endif
                        </div>
                        @if ($entry->log_name === BookingHistory::LOG)
                            <x-admin.booking-event-detail :entry="$entry" />
                        @elseif (in_array($entry->log_name, [RoomRateSheet::LOG, ExtrabedRateSheet::LOG], true))
                            <x-admin.rate-change-detail :entry="$entry" class="mt-0.5" />
                        @elseif ($changes !== [])
                            <ul class="mt-1 list-disc pl-5 text-slate-700">
                                @foreach ($changes as $change)
                                    <li class="break-words">{{ $change }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>

        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</x-layouts.admin>
