@php
    use App\Domain\Booking\BookingStatus;
    use App\Http\Controllers\BookingController;
    use App\Support\Money;
@endphp

{{-- Riwayat booking member di semua hotel, terbaru lebih dulu (matriks fitur C-14). --}}
<x-layouts.site :title="__('site.booking.history')">
    <x-site.page-header :title="__('site.booking.history')" :breadcrumbs="[__('site.booking.history') => null]" class="container-narrow" />

    <div class="container-narrow pt-6 pb-16 sm:pt-8">
        @if ($bookings->isEmpty())
            <x-site.empty icon="receipt">{{ __('site.booking.history_empty') }}</x-site.empty>
            <p class="mt-6 text-center">
                <a href="{{ route('search') }}" class="btn-brand">
                    <x-site.icon name="search" class="size-4" :stroke="2.5" />
                    {{ __('site.search.all_hotels') }}
                </a>
            </p>
        @else
            {{-- Kartu perjalanan seperti halaman Trips Airbnb: ubin tanggal check-in, kamar, status, dan tindakan. --}}
            <ul class="grid gap-5 lg:grid-cols-2">
                @foreach ($bookings as $booking)
                    @php
                        $status = $booking->effectiveStatus();
                        $line = $booking->rooms->first();
                        $hotelUrl = $booking->hotel?->url();
                        $detailUrl = $hotelUrl !== null ? $hotelUrl.route('bookings.show', ['code' => $booking->code], false) : null;
                        $payment = BookingController::payable($booking);
                        $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
                    @endphp
                    <li class="card flex flex-col p-5 sm:p-6">
                        <div class="flex flex-1 gap-5">
                            <div class="hidden w-20 shrink-0 flex-col items-center justify-center self-start rounded-xl bg-soft py-3 text-center sm:flex" aria-hidden="true">
                                <span class="text-xs leading-4 font-semibold text-muted uppercase">{{ $booking->check_in_date->translatedFormat('M') }}</span>
                                <span class="text-[1.75rem] leading-8 font-bold text-ink">{{ $booking->check_in_date->format('j') }}</span>
                                <span class="text-xs leading-4 text-muted">{{ $booking->check_in_date->format('Y') }}</span>
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-brand-600">{{ $booking->hotel?->name }}</p>
                                <h2 class="mt-0.5 text-lg leading-snug font-semibold text-ink">
                                    {{ $line?->room_name }}@if ($line !== null) × {{ $line->quantity }}@endif
                                </h2>
                                <p class="mt-1 text-sm leading-relaxed text-muted">
                                    {{ __('site.search.summary', [
                                        'check_in' => $booking->check_in_date->translatedFormat('j F Y'),
                                        'check_out' => $booking->check_out_date->translatedFormat('j F Y'),
                                        'nights' => trans_choice('site.search.nights_count', $nights, ['count' => $nights]),
                                        'guests' => trans_choice('site.search.guests_count', $booking->guest_count, ['count' => $booking->guest_count]),
                                        'rooms' => trans_choice('site.search.rooms_count', (int) $line?->quantity, ['count' => (int) $line?->quantity]),
                                    ]) }}
                                </p>
                                <p class="mt-1 text-xs text-muted">{{ __('site.booking.code') }}: <span class="font-medium text-ink-soft">{{ $booking->code }}</span></p>

                                {{-- Status di kiri dan total di kanan, satu baris di bawah rincian. --}}
                                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                                    <span @class([
                                        'badge',
                                        'badge-warning' => $status === BookingStatus::Pending,
                                        'badge-success' => $status === BookingStatus::Paid,
                                        'badge-neutral' => ! in_array($status, [BookingStatus::Pending, BookingStatus::Paid], true),
                                    ])>{{ __('site.booking.status.'.$status->value) }}</span>
                                    <p class="text-lg font-semibold text-ink">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</p>
                                </div>
                            </div>
                        </div>

                        @if ($payment !== null || $detailUrl !== null)
                            <div class="mt-5 flex flex-wrap gap-3 border-t border-line-soft pt-5">
                                @if ($payment !== null)
                                    <a href="{{ $payment->checkout_url }}" class="btn-brand btn-sm">{{ __('site.booking.pay_now') }}</a>
                                @endif
                                @if ($detailUrl !== null)
                                    <a href="{{ $detailUrl }}" class="btn-outline btn-sm">
                                        {{ __('site.booking.view') }} <span class="sr-only">{{ $booking->code }}</span>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-12">{{ $bookings->links() }}</div>
        @endif
    </div>
</x-layouts.site>
