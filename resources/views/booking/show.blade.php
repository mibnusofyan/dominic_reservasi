@php
    use App\Domain\Booking\BookingStatus;
    use App\Support\Money;

    $status = $booking->status;
    // Booking lunas yang tanggal check-out-nya sudah lewat: tamu sudah menginap dan bisa menulis ulasan.
    $stayed = $booking->isReviewable();
    $line = $booking->rooms->first();
    $nights = $booking->check_in_date->diffInDays($booking->check_out_date);
    $card = 'rounded-sm border border-stone-200 bg-white p-6 shadow-sm';
    $title = 'font-display text-lg font-bold text-stone-800';
    $details = array_filter([
        __('site.booking.room') => $line !== null ? $line->room_name.' × '.$line->quantity : null,
        __('site.booking.check_in') => $booking->check_in_date->translatedFormat('l, j F Y'),
        __('site.booking.check_out') => $booking->check_out_date->translatedFormat('l, j F Y'),
        __('site.booking.nights') => trans_choice('site.search.nights_count', (int) $nights, ['count' => (int) $nights]),
        __('site.booking.guests') => trans_choice('site.search.guests_count', $booking->guest_count, ['count' => $booking->guest_count]),
        __('site.booking.extrabeds') => $booking->extrabed_quantity > 0 ? (string) $booking->extrabed_quantity : null,
        __('site.booking.pickup') => $booking->pickup_point !== null ? __('site.checkout.pickup_points.'.$booking->pickup_point->value) : null,
        __('site.booking.guest_name') => $booking->guest_name,
        __('site.booking.phone') => $booking->guest_phone,
    ], fn ($value) => $value !== null && $value !== '');
@endphp

{{-- Status dan rincian satu booking milik member yang sedang masuk (matriks fitur C-13). --}}
<x-layouts.site :title="__('site.booking.title', ['code' => $booking->code])">
    <x-site.page-header :title="__('site.booking.title', ['code' => $booking->code])"
                        :breadcrumbs="[__('site.booking.history') => route('bookings.index'), $booking->code => null]" />

    <div class="mx-auto max-w-3xl space-y-6 px-4 py-10">
        <section role="status" @class([
            'rounded-sm border px-5 py-4',
            'border-amber-200 bg-amber-50 text-amber-900' => $status === BookingStatus::Pending,
            'border-green-200 bg-green-50 text-green-900' => $status === BookingStatus::Paid,
            'border-stone-200 bg-stone-50 text-stone-800' => ! in_array($status, [BookingStatus::Pending, BookingStatus::Paid], true),
        ])>
            <p class="font-bold">{{ __('site.booking.status.'.$status->value) }}</p>
            <p class="mt-1 text-sm leading-relaxed">
                {{ __('site.booking.status_detail.'.($stayed ? 'stayed' : $status->value), ['time' => $booking->expires_at?->translatedFormat('j F Y, H:i') ?? '']) }}
            </p>
            @if ($status === BookingStatus::Pending && $payment !== null)
                <a href="{{ $payment->checkout_url }}" class="btn-brand mt-4 inline-block">{{ __('site.booking.pay_now') }}</a>
                {{-- Setelah membayar, tamu dikembalikan Doku ke halaman ini, kadang sebelum notifikasi pembayarannya sampai. --}}
                <p class="mt-3 text-xs">{{ __('site.booking.paid_hint') }}</p>
            @endif
            @if ($invoiceUrl !== null)
                <a href="{{ $invoiceUrl }}" class="btn-brand mt-4 inline-block">{{ __('site.invoice.download') }}</a>
            @endif
        </section>

        @if ($stayed)
            <section aria-labelledby="ulasan" class="{{ $card }}">
                <h2 id="ulasan" class="{{ $title }}">{{ __('site.review.heading') }}</h2>
                @if ($reviewUrl !== null)
                    <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ __('site.review.invite') }}</p>
                    <a href="{{ $reviewUrl }}" class="btn-brand mt-4 inline-block">{{ __('site.review.write') }}</a>
                @else
                    <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ __('site.review.received') }} {{ __('site.review.moderation') }}</p>
                @endif
            </section>
        @endif

        <section aria-labelledby="rincian" class="{{ $card }}">
            <h2 id="rincian" class="{{ $title }}">{{ __('site.booking.details') }}</h2>
            <dl class="mt-4 divide-y divide-stone-200 text-sm">
                @foreach ($details as $label => $value)
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-stone-500">{{ $label }}</dt>
                        <dd class="text-right font-bold text-stone-800">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($booking->special_request)
                <h3 class="mt-4 text-sm font-bold text-stone-700">{{ __('site.booking.special_request') }}</h3>
                <p class="mt-1 text-sm leading-relaxed whitespace-pre-line text-stone-700">{{ $booking->special_request }}</p>
            @endif
        </section>

        <section aria-labelledby="harga" class="{{ $card }}">
            <h2 id="harga" class="{{ $title }}">{{ __('site.booking.price') }}</h2>
            <dl class="mt-4 divide-y divide-stone-200 text-sm">
                <div class="flex justify-between gap-4 py-2">
                    <dt class="text-stone-500">{{ __('site.booking.room_subtotal') }}</dt>
                    <dd class="font-bold text-stone-800">{{ Money::rupiah($booking->room_subtotal) }}</dd>
                </div>
                @if ($booking->extrabed_total > 0)
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-stone-500">{{ __('site.booking.extrabed_total') }}</dt>
                        <dd class="font-bold text-stone-800">{{ Money::rupiah($booking->extrabed_total) }}</dd>
                    </div>
                @endif
                @forelse ($booking->discounts as $discount)
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-stone-500">{{ __('site.booking.discount_types.'.$discount->type->value, ['code' => $discount->promoCode?->code]) }}</dt>
                        <dd class="font-bold text-stone-800">−{{ Money::rupiah($discount->amount) }}</dd>
                    </div>
                @empty
                    @if ($booking->discount_total > 0)
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-stone-500">{{ __('site.booking.discount') }}</dt>
                            <dd class="font-bold text-stone-800">−{{ Money::rupiah($booking->discount_total) }}</dd>
                        </div>
                    @endif
                @endforelse
                @if ($booking->payment_fee > 0)
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-stone-500">{{ __('site.booking.fee') }}</dt>
                        <dd class="font-bold text-stone-800">{{ Money::rupiah($booking->payment_fee) }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-3 text-base font-bold">
                    <dt class="text-stone-800">{{ __('site.booking.amount_due') }}</dt>
                    <dd class="text-stone-900">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</dd>
                </div>
            </dl>
        </section>
    </div>
</x-layouts.site>
