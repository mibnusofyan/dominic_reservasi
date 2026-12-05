@php
    use App\Support\Money;

    $number = fn (int $value): string => number_format($value, 0, ',', '.');
    // Kartu angka hotel aktif, hanya untuk modul yang boleh dibuka staf ini; setiap kartu menautkan ke modulnya.
    $cards = [];
    if ($hotel !== null) {
        $date = $today->toDateString();
        if ($bookings !== null) {
            $cards[] = [
                'label' => 'Booking lunas bulan ini', 'value' => $number($bookings['paid']),
                'note' => 'Senilai '.Money::rupiah($bookings['value']).', dihitung dari tanggal booking.',
                'url' => route('admin.bookings.index', ['status' => 'paid', 'date' => 'created', 'from' => $today->startOfMonth()->toDateString(), 'to' => $date]),
            ];
            $cards[] = [
                'label' => 'Menunggu bayar', 'value' => $number($bookings['pending']),
                'note' => 'Kamarnya ditahan sampai batas bayar.',
                'url' => route('admin.bookings.index', ['status' => 'pending']),
            ];
            $cards[] = [
                'label' => 'Check-in hari ini', 'value' => $number($bookings['check_ins']),
                'note' => 'Booking lunas yang check-in '.$today->translatedFormat('j F Y').'.',
                'url' => route('admin.bookings.index', ['status' => 'paid', 'date' => 'check_in', 'from' => $date, 'to' => $date]),
            ];
        }
        if ($rooms !== null) {
            $cards[] = [
                'label' => 'Kamar aktif', 'value' => $number($rooms['active']),
                'note' => $rooms['inactive'] > 0 ? 'Ditambah '.$number($rooms['inactive']).' kamar nonaktif.' : 'Tidak ada kamar nonaktif.',
                'url' => route('admin.rooms.index'),
            ];
        }
        if ($promos !== null) {
            $cards[] = ['label' => 'Promo', 'value' => $number($promos), 'note' => 'Promo yang tampil di situs hotel.', 'url' => route('admin.promos.index')];
        }
        if ($events !== null) {
            $cards[] = [
                'label' => 'Event mendatang', 'value' => $number($events['upcoming']),
                'note' => 'Dari '.$number($events['total']).' event; event tanpa tanggal tidak dihitung.',
                'url' => route('admin.events.index'),
            ];
        }
        if ($pendingReviews !== null) {
            $cards[] = [
                'label' => 'Ulasan menunggu moderasi', 'value' => $number($pendingReviews),
                'note' => 'Baru tampil di situs setelah ditampilkan staf.',
                'url' => route('admin.reviews.index', ['status' => 'pending']),
            ];
        }
    }
@endphp

{{-- Dashboard hotel aktif (matriks fitur E-04): angka utama dan booking lunas terbaru, menurut hak staf. --}}
<x-layouts.admin title="Dashboard">
    @if ($hotel === null)
        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-600">
            Akun Anda belum ditugaskan ke hotel mana pun. Hubungi super admin.
        </div>
    @else
        <p class="text-sm text-slate-600">
            Anda sedang mengelola <span class="font-medium text-slate-900">{{ $hotel->name }}</span>. Angka per
            {{ $today->translatedFormat('j F Y') }}.
        </p>

        @unless ($hasModules)
            <div class="mt-4 rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-600">
                Belum ada modul yang bisa Anda buka di hotel ini. Hubungi super admin untuk mengatur posisi Anda.
            </div>
        @endunless

        @if ($cards !== [])
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Ringkasan {{ $hotel->name }}">
                @foreach ($cards as $card)
                    <li>
                        <a href="{{ $card['url'] }}" class="block h-full rounded-lg border border-slate-200 bg-white p-5 transition-shadow duration-200 hover:shadow-card">
                            <span class="block text-sm text-slate-600">{{ $card['label'] }}</span>
                            <span class="mt-2 block text-[2rem] leading-none font-bold tracking-tight text-ink">{{ $card['value'] }}</span>
                            <span class="mt-3 block text-xs leading-5 text-muted">{{ $card['note'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($latest !== null)
            <div class="mt-6 flex flex-wrap items-baseline justify-between gap-3">
                <h2 class="text-lg font-semibold text-ink">Booking lunas terbaru</h2>
                <a href="{{ route('admin.bookings.index', ['status' => 'paid']) }}" class="admin-link text-sm">Lihat semua booking lunas</a>
            </div>

            @if ($latest->isEmpty())
                <x-admin.empty class="mt-3">Belum ada booking lunas di hotel ini.</x-admin.empty>
            @else
                <x-admin.table caption="Booking lunas terbaru" class="mt-3">
                    <x-slot:head>
                        <tr>
                            <th scope="col" class="px-3 py-3">Kode</th>
                            <th scope="col" class="px-3 py-3">Tamu</th>
                            <th scope="col" class="px-3 py-3">Menginap</th>
                            <th scope="col" class="px-3 py-3">Kamar</th>
                            <th scope="col" class="px-3 py-3 text-right">Total</th>
                            <th scope="col" class="px-3 py-3">Tanggal booking</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($latest as $booking)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-3 font-mono whitespace-nowrap">
                                <a href="{{ route('admin.bookings.show', ['code' => $booking->code]) }}" class="admin-link">{{ $booking->code }}</a>
                            </td>
                            <td class="min-w-40 px-3 py-3">{{ $booking->guest_name }}</td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                {{ $booking->check_in_date->translatedFormat('j M Y') }} – {{ $booking->check_out_date->translatedFormat('j M Y') }}
                            </td>
                            <td class="px-3 py-3">
                                @foreach ($booking->rooms as $line)
                                    <div>{{ $line->room_name }} × {{ $line->quantity }}</div>
                                @endforeach
                            </td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</td>
                            <td class="px-3 py-3 whitespace-nowrap text-slate-600">{{ $booking->created_at?->translatedFormat('j M Y') }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        @endif
    @endif
</x-layouts.admin>
