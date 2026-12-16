@php
    use App\Domain\Booking\BookingStatus;
    use App\Support\Money;

    $status = $booking->effectiveStatus();
    // Booking lunas yang tanggal check-out-nya sudah lewat: tamu sudah menginap dan bisa menulis ulasan.
    $stayed = $booking->isReviewable();
    $line = $booking->rooms->first();
    $nights = $booking->check_in_date->diffInDays($booking->check_out_date);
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

    $tone = match ($status) {
        BookingStatus::Pending => ['panel' => 'border-warning/25 bg-warning-soft', 'icon' => 'clock', 'color' => 'text-warning'],
        BookingStatus::Paid => ['panel' => 'border-success/25 bg-success-soft', 'icon' => 'check-circle', 'color' => 'text-success'],
        default => ['panel' => 'border-line bg-soft', 'icon' => 'info', 'color' => 'text-ink'],
    };
@endphp

{{-- Status dan rincian satu booking milik member yang sedang masuk (matriks fitur C-13). --}}
<x-layouts.site :title="__('site.booking.title', ['code' => $booking->code])">
    <x-site.page-header :title="__('site.booking.title', ['code' => $booking->code])" class="container-narrow"
                        :breadcrumbs="[__('site.booking.history') => route('bookings.index'), $booking->code => null]" />

    <div class="container-narrow grid gap-10 pt-6 pb-16 sm:pt-8 lg:grid-cols-[minmax(0,1fr)_24rem] lg:gap-16 xl:grid-cols-[minmax(0,1fr)_26rem] xl:gap-24">
        <div class="min-w-0 space-y-10">
            <section role="status" class="rounded-card border p-6 sm:p-7 {{ $tone['panel'] }}">
                <div class="flex items-start gap-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white shadow-badge {{ $tone['color'] }}" aria-hidden="true">
                        <x-site.icon :name="$tone['icon']" class="size-5.5" :stroke="1.75" />
                    </span>
                    <div class="min-w-0 text-ink">
                        <p class="text-lg leading-7 font-semibold">{{ __('site.booking.status.'.$status->value) }}</p>
                        <p class="mt-1 leading-relaxed text-ink-soft">
                            {{ __('site.booking.status_detail.'.($stayed ? 'stayed' : $status->value), ['time' => $booking->expires_at?->translatedFormat('j F Y, H:i') ?? '']) }}
                        </p>
                        @if ($status === BookingStatus::Pending && $payment !== null)
                            <a href="{{ $payment->checkout_url }}" class="btn-brand mt-5">{{ __('site.booking.pay_now') }}</a>
                            {{-- Setelah membayar, tamu dikembalikan Doku ke halaman ini, kadang sebelum notifikasi pembayarannya sampai. --}}
                            <p class="mt-3 text-sm text-ink-soft">{{ __('site.booking.paid_hint') }}</p>
                        @endif
                        @if ($invoiceUrl !== null)
                            <a href="{{ $invoiceUrl }}" class="btn-dark mt-5">
                                <x-site.icon name="download" class="size-4" :stroke="2" />
                                {{ __('site.invoice.download') }}
                            </a>
                        @endif
                    </div>
                </div>
            </section>

            @if ($stayed)
                <section aria-labelledby="ulasan" class="card flex flex-col gap-5 p-6 sm:flex-row sm:items-center sm:p-7">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-soft text-ink" aria-hidden="true">
                        <x-site.icon name="star" class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="ulasan" class="text-lg leading-7 font-semibold text-ink">{{ __('site.review.heading') }}</h2>
                        @if ($reviewUrl !== null)
                            <p class="mt-1 leading-relaxed text-muted">{{ __('site.review.invite') }}</p>
                        @else
                            <p class="mt-1 leading-relaxed text-muted">{{ __('site.review.received') }} {{ __('site.review.moderation') }}</p>
                        @endif
                    </div>
                    @if ($reviewUrl !== null)
                        <a href="{{ $reviewUrl }}" class="btn-dark shrink-0">{{ __('site.review.write') }}</a>
                    @endif
                </section>
            @endif

            <section aria-labelledby="rincian">
                <h2 id="rincian" class="section-heading">{{ __('site.booking.details') }}</h2>
                {{-- Label kecil di atas nilainya, dua kolom seperti rincian reservasi Airbnb. --}}
                <dl class="mt-6 grid gap-x-8 gap-y-6 border-t border-line-soft pt-6 sm:grid-cols-2">
                    @foreach ($details as $label => $value)
                        <div>
                            <dt class="text-sm text-muted">{{ $label }}</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($booking->special_request)
                    <div class="mt-6 border-t border-line-soft pt-6">
                        <h3 class="text-sm text-muted">{{ __('site.booking.special_request') }}</h3>
                        <p class="mt-1 leading-relaxed whitespace-pre-line text-ink">{{ $booking->special_request }}</p>
                    </div>
                @endif
            </section>
        </div>

        <aside>
            <section aria-labelledby="harga" class="card-elevated p-6 lg:sticky lg:top-28">
                <h2 id="harga" class="text-lg leading-6 font-semibold text-ink">{{ __('site.booking.price') }}</h2>
                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-4 text-ink">
                        <dt>{{ __('site.booking.room_subtotal') }}</dt>
                        <dd>{{ Money::rupiah($booking->room_subtotal) }}</dd>
                    </div>
                    @if ($booking->extrabed_total > 0)
                        <div class="flex justify-between gap-4 text-ink">
                            <dt>{{ __('site.booking.extrabed_total') }}</dt>
                            <dd>{{ Money::rupiah($booking->extrabed_total) }}</dd>
                        </div>
                    @endif
                    @forelse ($booking->discounts as $discount)
                        <div class="flex justify-between gap-4 text-success">
                            <dt>{{ __('site.booking.discount_types.'.$discount->type->value, ['code' => $discount->promoCode?->code]) }}</dt>
                            <dd class="font-semibold">−{{ Money::rupiah($discount->amount) }}</dd>
                        </div>
                    @empty
                        @if ($booking->discount_total > 0)
                            <div class="flex justify-between gap-4 text-success">
                                <dt>{{ __('site.booking.discount') }}</dt>
                                <dd class="font-semibold">−{{ Money::rupiah($booking->discount_total) }}</dd>
                            </div>
                        @endif
                    @endforelse
                    @if ($booking->payment_fee > 0)
                        <div class="flex justify-between gap-4 text-ink">
                            <dt>{{ __('site.booking.fee') }}</dt>
                            <dd>{{ Money::rupiah($booking->payment_fee) }}</dd>
                        </div>
                    @endif
                    <div class="mt-5 flex justify-between gap-4 border-t border-line-soft pt-5 text-base font-semibold text-ink">
                        <dt>{{ __('site.booking.amount_due') }}</dt>
                        <dd>{{ Money::rupiah($booking->total + $booking->payment_fee) }}</dd>
                    </div>
                </dl>
            </section>
        </aside>
    </div>
</x-layouts.site>
