@php
    use App\Domain\Payment\PaymentStatus;
    use App\Support\Money;
@endphp

{{-- Halaman bayar tiruan untuk lokal dan tes, pengganti halaman bayar Doku. --}}
<x-layouts.site :title="__('site.fake_payment.title')">
    <x-site.page-header :title="__('site.fake_payment.title')" :breadcrumbs="[__('site.fake_payment.title') => null]" class="container-text max-w-lg" />

    <div class="container-text max-w-lg pt-6 pb-16">
        <p role="note" class="alert alert-warning">
            <x-site.icon name="info" class="mt-0.5 size-5" />
            <span>{{ __('site.fake_payment.notice') }}</span>
        </p>

        <div class="card-elevated mt-6 p-6">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ __('site.fake_payment.booking') }}</dt>
                    <dd class="font-semibold text-ink">{{ $booking->code }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-t border-line-soft pt-3 text-base">
                    <dt class="text-ink">{{ __('site.fake_payment.amount') }}</dt>
                    <dd class="font-semibold text-ink">{{ Money::rupiah($payment->amount) }}</dd>
                </div>
            </dl>

            @if ($payment->status === PaymentStatus::Pending)
                <form method="POST" action="{{ route('payments.fake.store', ['invoice' => $payment->invoice_number]) }}" class="mt-6 grid gap-3">
                    @csrf
                    <button type="submit" name="result" value="paid" class="btn-brand btn-lg btn-block">
                        <x-site.icon name="lock" class="size-4" :stroke="2" />
                        {{ __('site.fake_payment.paid') }}
                    </button>
                    <button type="submit" name="result" value="failed" class="btn-outline btn-block">
                        {{ __('site.fake_payment.failed') }}
                    </button>
                </form>
            @else
                <p class="mt-6 flex items-start gap-2 text-sm text-ink-soft">
                    <x-site.icon name="check-circle" class="mt-0.5 size-4.5 text-success" />
                    <span>{{ __('site.fake_payment.done') }}</span>
                </p>
            @endif
        </div>

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('bookings.show', ['code' => $booking->code]) }}" class="link">{{ __('site.fake_payment.back') }}</a>
        </p>
    </div>
</x-layouts.site>
