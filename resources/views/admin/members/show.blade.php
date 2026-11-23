@php
    use App\Domain\Staff\Staff;
    use App\Support\Money;

    $google = $member->socialAccounts->contains('provider', 'google');
    $dl = 'grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-[11rem_1fr] sm:gap-y-2';
    $dt = 'text-slate-500';
    $cell = 'px-3 py-2';
@endphp

{{-- Rincian member: akun, booking di hotel aktif, tautan password, dan jejak tindakan staf (matriks fitur E-19, E-20). Hash
     password tidak pernah ditampilkan (TL-06). --}}
<x-layouts.admin :title="'Member '.$member->displayName()">
    <p class="text-sm"><a href="{{ route('admin.members.index') }}" class="admin-link">Kembali ke daftar member</a></p>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-admin.card title="Akun">
            <dl class="{{ $dl }}">
                <dt class="{{ $dt }}">Nama</dt>
                <dd class="font-medium text-slate-900">{{ $member->displayName() }}</dd>
                <dt class="{{ $dt }}">Email</dt>
                <dd>
                    @if ($member->email === null)
                        —
                    @else
                        {{ $member->email }}
                        @if ($member->email_verified_at !== null)
                            <x-admin.badge tone="green" class="ml-1">Terverifikasi</x-admin.badge>
                        @else
                            <x-admin.badge tone="amber" class="ml-1">Belum terverifikasi</x-admin.badge>
                        @endif
                    @endif
                </dd>
                <dt class="{{ $dt }}">Telepon</dt>
                <dd>{{ $member->phone ?? '—' }}</dd>
                <dt class="{{ $dt }}">Negara</dt>
                <dd>{{ $member->country?->name ?? '—' }}</dd>
                <dt class="{{ $dt }}">Cara masuk</dt>
                <dd>
                    @if ($member->hasPassword() && $google)
                        Password dan Google
                    @elseif ($member->hasPassword())
                        Password
                    @elseif ($google)
                        Google
                    @else
                        Belum bisa masuk: belum punya password
                    @endif
                </dd>
                <dt class="{{ $dt }}">Email promosi</dt>
                <dd>{{ $member->accepts_marketing ? 'Bersedia menerima' : 'Tidak' }}</dd>
                <dt class="{{ $dt }}">Terdaftar</dt>
                <dd>
                    {{ $member->joined_at?->translatedFormat('j F Y') ?? '—' }}
                    @if ($member->createdByHotel !== null)
                        <span class="text-slate-500">(ditambahkan staf {{ $member->createdByHotel->name }})</span>
                    @endif
                </dd>
            </dl>
        </x-admin.card>

        <x-admin.card title="Tautan password">
            @if ($member->email === null)
                <p>Member ini tidak punya email, jadi tautan tidak bisa dikirim.</p>
            @else
                <p>
                    Kirim email berisi tautan untuk mengatur password baru ke <strong class="font-medium text-slate-900">{{ $member->email }}</strong>,
                    misalnya bila tamu lupa password atau selama ini hanya masuk lewat Google. Tautan mengarah ke situs
                    {{ $adminActiveHotel?->name }} dan berlaku {{ config('auth.passwords.members.expire') }} menit.
                </p>
                <p class="mt-2">Staf tidak pernah melihat atau menetapkan password tamu.</p>
                <form id="password-link" method="POST" action="{{ route('admin.members.password-link', ['member' => $member->id]) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="admin-btn">Kirim tautan atur password</button>
                </form>
            @endif
        </x-admin.card>
    </div>

    <x-admin.card :title="'Booking di '.$adminActiveHotel?->name" id="booking" class="mt-4">
        @if ($otherBookings !== null && $otherBookings > 0)
            <p class="mb-3 text-slate-600">Member ini juga punya {{ number_format($otherBookings, 0, ',', '.') }} booking di hotel lain.</p>
        @endif

        @if ($bookings->isEmpty())
            <p>Belum ada booking di hotel ini.</p>
        @else
            <p class="mb-3 text-slate-600" role="status">{{ number_format($bookings->total(), 0, ',', '.') }} booking</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <caption class="sr-only">Booking member ini di {{ $adminActiveHotel?->name }}</caption>
                    <thead class="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                        <tr class="border-b border-slate-200">
                            <th scope="col" class="{{ $cell }}">Kode</th>
                            <th scope="col" class="{{ $cell }}">Menginap</th>
                            <th scope="col" class="{{ $cell }}">Kamar</th>
                            <th scope="col" class="{{ $cell }}">Status</th>
                            <th scope="col" class="{{ $cell }} text-right">Total</th>
                            <th scope="col" class="{{ $cell }}">Dibuat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 align-top">
                        @foreach ($bookings as $booking)
                            <tr>
                                <td class="{{ $cell }} font-mono whitespace-nowrap">
                                    @if ($adminStaff->can('bookings.manage'))
                                        <a href="{{ route('admin.bookings.show', ['code' => $booking->code]) }}" class="admin-link">{{ $booking->code }}</a>
                                    @else
                                        {{ $booking->code }}
                                    @endif
                                </td>
                                <td class="{{ $cell }} whitespace-nowrap">
                                    {{ $booking->check_in_date->translatedFormat('j M Y') }} – {{ $booking->check_out_date->translatedFormat('j M Y') }}
                                </td>
                                <td class="{{ $cell }}">
                                    @foreach ($booking->rooms as $line)
                                        <div>{{ $line->room_name }} × {{ $line->quantity }}</div>
                                    @endforeach
                                </td>
                                <td class="{{ $cell }}"><x-admin.booking-status :status="$booking->status" /></td>
                                <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</td>
                                <td class="{{ $cell }} whitespace-nowrap text-slate-600">{{ $booking->created_at?->translatedFormat('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bookings->links() }}</div>
        @endif
    </x-admin.card>

    <x-admin.card title="Riwayat akun" class="mt-4">
        @if ($history->isEmpty())
            <p>Belum ada tindakan staf pada akun ini.</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($history as $entry)
                    @php($hotelName = $historyHotels[$entry->getProperty('hotel_id')] ?? null)
                    <li class="py-2 first:pt-0">
                        <div class="text-slate-900">{{ $entry->description }}</div>
                        <div class="text-xs text-slate-500">
                            {{ $entry->created_at?->translatedFormat('j F Y, H:i') }}
                            · {{ $entry->causer instanceof Staff ? $entry->causer->fullName() : 'Staf' }}{{ $hotelName !== null ? ', '.$hotelName : '' }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>
</x-layouts.admin>
