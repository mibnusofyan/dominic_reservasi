@php
    use App\Domain\Booking\BookingEvent;
    use App\Domain\Booking\BookingSource;
    use App\Domain\Booking\BookingStatus;
    use App\Domain\Booking\CancelBooking;
    use App\Domain\Member\Member;
    use App\Domain\Payment\GatewayCode;
    use App\Domain\Staff\Staff;
    use App\Http\Admin\StatusBadge;
    use App\Support\Money;

    $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
    $nightLines = $booking->nights->sortBy('date');
    // Booking lama hasil impor tidak punya harga per malam; rinciannya satu baris kamar.
    $perNight = $nightLines->isNotEmpty() && $nightLines->every(fn ($night) => $night->unit_price !== null);
    $roomNames = $booking->rooms->pluck('room_name', 'id');
    $dl = 'grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-[11rem_1fr] sm:gap-y-2';
    $dt = 'text-slate-500';
    $cell = 'px-3 py-2';
@endphp

{{-- Rincian satu booking hotel aktif beserta riwayat tagihannya (matriks fitur E-27). --}}
<x-layouts.admin :title="'Booking '.$booking->code">
    <p class="text-sm"><a href="{{ $backUrl }}" class="admin-link">Kembali ke daftar booking</a></p>

    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-slate-600">
        <x-admin.booking-status :status="$booking->status" />
        <span>Dibuat {{ $booking->created_at?->translatedFormat('j F Y, H:i') }}</span>
        @if ($booking->paid_at !== null)
            <span>Lunas {{ $booking->paid_at->translatedFormat('j F Y, H:i') }}</span>
        @endif
        @if ($booking->cancelled_at !== null)
            <span>Dibatalkan {{ $booking->cancelled_at->translatedFormat('j F Y, H:i') }}</span>
        @endif
        @if ($invoiceUrl !== null)
            <a href="{{ $invoiceUrl }}" class="admin-btn-secondary">Unduh invoice (PDF)</a>
        @endif
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-admin.card title="Tamu">
            <dl class="{{ $dl }}">
                <dt class="{{ $dt }}">Nama tamu</dt>
                <dd class="font-medium text-slate-900">{{ $booking->guest_name }}</dd>
                <dt class="{{ $dt }}">Email</dt>
                <dd>{{ $booking->guest_email ?? '—' }}</dd>
                <dt class="{{ $dt }}">Telepon</dt>
                <dd>{{ $booking->guest_phone ?? '—' }}</dd>
                <dt class="{{ $dt }}">Akun member</dt>
                <dd>
                    @if ($booking->member->trashed())
                        {{ $booking->member->displayName() }}
                        <span class="text-slate-500">(akun sudah dihapus)</span>
                    @elseif ($adminStaff->can('members.manage'))
                        <a href="{{ route('admin.members.show', ['member' => $booking->member->id]) }}" class="admin-link">{{ $booking->member->displayName() }}</a>
                    @else
                        {{ $booking->member->displayName() }}
                    @endif
                </dd>
            </dl>
        </x-admin.card>

        <x-admin.card title="Menginap">
            <dl class="{{ $dl }}">
                <dt class="{{ $dt }}">Check-in</dt>
                <dd>{{ $booking->check_in_date->translatedFormat('l, j F Y') }}</dd>
                <dt class="{{ $dt }}">Check-out</dt>
                <dd>{{ $booking->check_out_date->translatedFormat('l, j F Y') }}</dd>
                <dt class="{{ $dt }}">Lama dan tamu</dt>
                <dd>{{ $nights }} malam · {{ $booking->guest_count }} tamu</dd>
                <dt class="{{ $dt }}">Kamar</dt>
                <dd>
                    @foreach ($booking->rooms as $line)
                        <div>{{ $line->room_name }} × {{ $line->quantity }}</div>
                    @endforeach
                </dd>
                @if ($booking->extrabed_quantity > 0)
                    <dt class="{{ $dt }}">Extrabed</dt>
                    <dd>{{ $booking->extrabed_quantity }}</dd>
                @endif
                <dt class="{{ $dt }}">Penjemputan</dt>
                <dd>{{ $booking->pickup_point !== null ? __('site.checkout.pickup_points.'.$booking->pickup_point->value, [], 'id') : '—' }}</dd>
                <dt class="{{ $dt }}">Sumber</dt>
                <dd>{{ $booking->source === BookingSource::Mobile ? 'Aplikasi mobile' : 'Situs web' }}</dd>
            </dl>
            @if ($booking->special_request)
                <h3 class="mt-4 font-medium text-slate-900">Permintaan khusus</h3>
                <p class="mt-1 whitespace-pre-line">{{ $booking->special_request }}</p>
            @endif
        </x-admin.card>
    </div>

    <x-admin.card title="Rincian harga" class="mt-4">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <caption class="sr-only">Rincian harga booking {{ $booking->code }}</caption>
                <thead class="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                    <tr class="border-b border-slate-200">
                        <th scope="col" class="{{ $cell }}">Keterangan</th>
                        <th scope="col" class="{{ $cell }} text-right">Jumlah</th>
                        <th scope="col" class="{{ $cell }} text-right">Harga</th>
                        <th scope="col" class="{{ $cell }} text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @if ($perNight)
                        @foreach ($nightLines as $night)
                            <tr>
                                <td class="{{ $cell }}">{{ $roomNames[$night->booking_room_id] ?? '' }}, malam {{ $night->date->translatedFormat('D, j M Y') }}</td>
                                <td class="{{ $cell }} text-right">{{ $night->quantity }}</td>
                                <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah((int) $night->unit_price) }}</td>
                                <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah((int) $night->unit_price * $night->quantity) }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td class="{{ $cell }}">Kamar, {{ $nights }} malam</td>
                            <td class="{{ $cell }} text-right">{{ (int) $booking->rooms->sum('quantity') }}</td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah($booking->room_subtotal) }}</td>
                        </tr>
                    @endif
                    @if ($booking->extrabed_quantity > 0)
                        <tr>
                            <td class="{{ $cell }}">Extrabed, {{ $nights }} malam</td>
                            <td class="{{ $cell }} text-right">{{ $booking->extrabed_quantity }}</td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah($booking->extrabed_total) }}</td>
                        </tr>
                    @endif
                    @foreach ($booking->discounts as $discount)
                        <tr>
                            <td class="{{ $cell }}">{{ $discount->label }}</td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }} text-right whitespace-nowrap">– {{ Money::rupiah($discount->amount) }}</td>
                        </tr>
                    @endforeach
                    @if ($booking->payment_fee > 0)
                        <tr>
                            <td class="{{ $cell }}">Biaya admin</td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }}"></td>
                            <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah($booking->payment_fee) }}</td>
                        </tr>
                    @endif
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold text-slate-900">
                        <td class="{{ $cell }}" colspan="3">Total tagihan</td>
                        <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-admin.card>

    <x-admin.card title="Riwayat tagihan" class="mt-4">
        @if ($payments->isEmpty())
            <p>Booking ini tidak punya tagihan.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <caption class="sr-only">Riwayat tagihan booking {{ $booking->code }}</caption>
                    <thead class="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                        <tr class="border-b border-slate-200">
                            <th scope="col" class="{{ $cell }}">Nomor tagihan</th>
                            <th scope="col" class="{{ $cell }}">Penyedia</th>
                            <th scope="col" class="{{ $cell }} text-right">Nominal</th>
                            <th scope="col" class="{{ $cell }}">Status</th>
                            <th scope="col" class="{{ $cell }}">Metode</th>
                            <th scope="col" class="{{ $cell }}">Dibuat</th>
                            <th scope="col" class="{{ $cell }}">Batas bayar</th>
                            <th scope="col" class="{{ $cell }}">Dibayar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="{{ $cell }} font-mono">
                                    {{ $payment->invoice_number ?? '—' }}
                                    @if ($payment->gateway_reference)
                                        <div class="text-xs text-slate-500">Ref. {{ $payment->gateway_reference }}</div>
                                    @endif
                                </td>
                                <td class="{{ $cell }}">{{ $payment->gateway === GatewayCode::Doku ? 'Doku' : 'Tiruan (lokal)' }}</td>
                                <td class="{{ $cell }} text-right whitespace-nowrap">
                                    {{ Money::rupiah($payment->amount) }}
                                    @if ($payment->paid_amount !== null && $payment->paid_amount !== $payment->amount)
                                        <div class="text-xs text-red-700">Dibayar {{ Money::rupiah($payment->paid_amount) }}</div>
                                    @endif
                                </td>
                                <td class="{{ $cell }}"><x-admin.payment-status :status="$payment->status" /></td>
                                <td class="{{ $cell }}">{{ $payment->method ?? '—' }}</td>
                                <td class="{{ $cell }} whitespace-nowrap">{{ $payment->created_at?->translatedFormat('j M Y, H:i') }}</td>
                                <td class="{{ $cell }} whitespace-nowrap">{{ $payment->expires_at?->translatedFormat('j M Y, H:i') ?? '—' }}</td>
                                <td class="{{ $cell }} whitespace-nowrap">{{ $payment->paid_at?->translatedFormat('j M Y, H:i') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>

    <x-admin.card title="Ulasan" class="mt-4">
        <dl class="{{ $dl }}">
            <dt class="{{ $dt }}">Undangan ulasan</dt>
            <dd>{{ $booking->review_invited_at?->translatedFormat('j F Y, H:i') ?? 'Belum dikirim' }}</dd>
            <dt class="{{ $dt }}">Ulasan tamu</dt>
            <dd>
                @if ($booking->review === null)
                    Belum ada
                @else
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium text-slate-900">{{ $booking->review->rating }} dari 5</span>
                        <x-admin.review-status :status="$booking->review->status" />
                    </div>
                    @if ($booking->review->comment)
                        <p class="mt-1 whitespace-pre-line">{{ $booking->review->comment }}</p>
                    @endif
                @endif
            </dd>
        </dl>
    </x-admin.card>

    {{-- Jejak perubahan status (matriks fitur E-26). --}}
    <x-admin.card title="Riwayat status" class="mt-4">
        @if ($history->isEmpty())
            <p>Belum ada catatan. Riwayat status dicatat sejak sistem baru; booking dari sistem lama tidak punya riwayat.</p>
        @else
            <ol class="space-y-3">
                @foreach ($history as $entry)
                    @php
                        $causer = $entry->causer;
                        $actor = match (true) {
                            $causer instanceof Staff => 'Staf: '.$causer->fullName(),
                            $causer instanceof Member => 'Tamu: '.$causer->displayName(),
                            $entry->causer_type !== null => 'Akun yang sudah dihapus',
                            default => 'Sistem',
                        };
                        $from = BookingStatus::tryFrom((string) $entry->getProperty('from'));
                    @endphp
                    <li class="border-l-2 border-slate-200 pl-3">
                        <div class="flex flex-wrap gap-x-3 text-xs text-slate-500">
                            <span>{{ $entry->created_at?->translatedFormat('j M Y, H:i') }}</span>
                            <span>{{ $actor }}</span>
                        </div>
                        <div class="font-medium text-slate-900">{{ $entry->description }}</div>
                        @if ($entry->event === BookingEvent::Cancelled->value)
                            <p class="mt-1 whitespace-pre-line">Alasan: {{ $entry->getProperty('reason') }}</p>
                            <p class="text-xs text-slate-500">
                                @if ($from !== null) Sebelumnya {{ StatusBadge::booking($from)[0] }} · @endif
                                {{ $entry->getProperty('guest_notified') ? 'Email pemberitahuan dikirim ke tamu' : 'Tanpa email ke tamu' }}
                            </p>
                        @elseif ($entry->getProperty('invoice_number') !== null)
                            <p class="text-xs text-slate-500">
                                Tagihan {{ $entry->getProperty('invoice_number') }}
                                @if ($entry->getProperty('amount') !== null) · {{ Money::rupiah((int) $entry->getProperty('amount')) }} @endif
                                @if ($entry->getProperty('method')) · {{ $entry->getProperty('method') }} @endif
                            </p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </x-admin.card>

    {{-- Pembatalan oleh staf (matriks fitur E-28), hanya untuk booking yang masih menunggu atau lunas. --}}
    @if ($booking->status->holdsInventory())
        <x-admin.card title="Batalkan booking" class="mt-4">
            <p>
                Stok kamar, extrabed, dan kuota kode promo booking ini kembali tersedia, dan tagihan yang masih menunggu tidak
                bisa dibayar lagi. Pembatalan tidak mengembalikan dana: bila booking sudah lunas, pengembalian dana diurus hotel
                di luar sistem.
            </p>
            <form method="POST" action="{{ route('admin.bookings.cancel', ['code' => $booking->code]) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="status" value="{{ $booking->status->value }}">
                <div>
                    <label for="reason" class="block text-sm font-medium text-slate-700">Alasan pembatalan</label>
                    <textarea id="reason" name="reason" rows="3" maxlength="{{ CancelBooking::MAX_REASON }}" required
                              aria-describedby="reason-hint @error('reason') reason-error @enderror"
                              @error('reason') aria-invalid="true" @enderror
                              class="admin-input mt-1">{{ old('reason') }}</textarea>
                    <p id="reason-hint" class="mt-1 text-xs text-slate-500">Hanya terlihat oleh staf, tidak dikirim ke tamu.</p>
                    @error('reason')
                        <p id="reason-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                    @error('status')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="notify_guest" value="1" class="mt-0.5"
                           @checked(session()->hasOldInput() ? old('notify_guest') : true)>
                    <span>Kirim email pemberitahuan ke tamu ({{ $booking->member->email }})</span>
                </label>
                <button type="submit" class="admin-btn-danger">Batalkan booking</button>
            </form>
        </x-admin.card>
    @endif
</x-layouts.admin>
