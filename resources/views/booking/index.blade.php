@php
    use App\Domain\Booking\BookingStatus;
    use App\Http\Controllers\BookingController;
    use App\Support\Money;
@endphp

{{-- Riwayat booking member di semua hotel, terbaru lebih dulu (matriks fitur C-14). --}}
<x-layouts.site :title="__('site.booking.history')">
    <x-site.page-header :title="__('site.booking.history')" :breadcrumbs="[__('site.booking.history') => null]" />

    <div class="mx-auto max-w-4xl px-4 py-10">
        @if ($bookings->isEmpty())
            <x-site.empty>{{ __('site.booking.history_empty') }}</x-site.empty>
            <p class="mt-6 text-center">
                <a href="{{ route('search') }}" class="btn-brand inline-block">{{ __('site.search.all_hotels') }}</a>
            </p>
        @else
            <ul class="space-y-4">
                @foreach ($bookings as $booking)
                    @php
                        $line = $booking->rooms->first();
                        $hotelUrl = $booking->hotel?->url();
                        $detailUrl = $hotelUrl !== null ? $hotelUrl.route('bookings.show', ['code' => $booking->code], false) : null;
                        $payment = BookingController::payable($booking);
                        $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
                    @endphp
                    <li class="rounded-sm border border-stone-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-xs font-black tracking-wide text-brand-600 uppercase">{{ $booking->hotel?->name }}</p>
                                <h2 class="font-display text-lg font-bold text-stone-800">
                                    {{ $line?->room_name }}@if ($line !== null) × {{ $line->quantity }}@endif
                                </h2>
                                <p class="mt-1 text-sm text-stone-600">
                                    {{ __('site.search.summary', [
                                        'check_in' => $booking->check_in_date->translatedFormat('j F Y'),
                                        'check_out' => $booking->check_out_date->translatedFormat('j F Y'),
                                        'nights' => trans_choice('site.search.nights_count', $nights, ['count' => $nights]),
                                        'guests' => trans_choice('site.search.guests_count', $booking->guest_count, ['count' => $booking->guest_count]),
                                        'rooms' => trans_choice('site.search.rooms_count', (int) $line?->quantity, ['count' => (int) $line?->quantity]),
                                    ]) }}
                                </p>
                                <p class="mt-1 text-xs text-stone-500">{{ __('site.booking.code') }}: {{ $booking->code }}</p>
                            </div>
                            {{-- Di layar kecil status dan harga turun ke baris sendiri, berdampingan dan rata kiri. --}}
                            <div class="flex items-center gap-3 sm:block sm:text-right">
                                <span @class([
                                    'inline-block rounded-sm border px-2 py-0.5 text-xs font-bold',
                                    'border-amber-200 bg-amber-50 text-amber-900' => $booking->status === BookingStatus::Pending,
                                    'border-green-200 bg-green-50 text-green-900' => $booking->status === BookingStatus::Paid,
                                    'border-stone-200 bg-stone-50 text-stone-700' => ! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Paid], true),
                                ])>{{ __('site.booking.status.'.$booking->status->value) }}</span>
                                <p class="font-display text-lg font-bold text-stone-800 sm:mt-2">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</p>
                            </div>
                        </div>

                        @if ($payment !== null || $detailUrl !== null)
                            <div class="mt-4 flex flex-wrap gap-3">
                                @if ($payment !== null)
                                    <a href="{{ $payment->checkout_url }}" class="btn-brand">{{ __('site.booking.pay_now') }}</a>
                                @endif
                                @if ($detailUrl !== null)
                                    <a href="{{ $detailUrl }}" class="rounded-sm border border-stone-300 px-4 py-2 text-sm font-bold text-stone-700 hover:border-brand-600 hover:text-brand-600">
                                        {{ __('site.booking.view') }} <span class="sr-only">{{ $booking->code }}</span>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-8">{{ $bookings->links() }}</div>
        @endif
    </div>
</x-layouts.site>
