@php
    use App\Domain\Payment\PaymentStatus;
    use App\Support\Money;
@endphp

{{-- Halaman bayar tiruan untuk lokal dan tes, pengganti halaman bayar Doku. --}}
<x-layouts.site :title="__('site.fake_payment.title')">
    <x-site.page-header :title="__('site.fake_payment.title')" :breadcrumbs="[__('site.fake_payment.title') => null]" />

    <div class="mx-auto max-w-md px-4 py-10">
        <p role="note" class="rounded-sm border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-900">{{ __('site.fake_payment.notice') }}</p>

        <dl class="mt-6 divide-y divide-stone-200 border-y border-stone-200 text-sm">
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-stone-500">{{ __('site.fake_payment.booking') }}</dt>
                <dd class="font-bold text-stone-800">{{ $booking->code }}</dd>
            </div>
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-stone-500">{{ __('site.fake_payment.amount') }}</dt>
                <dd class="font-bold text-stone-800">{{ Money::rupiah($payment->amount) }}</dd>
            </div>
        </dl>

        @if ($payment->status === PaymentStatus::Pending)
            <form method="POST" action="{{ route('payments.fake.store', ['invoice' => $payment->invoice_number]) }}" class="mt-6 grid gap-3">
                @csrf
                <button type="submit" name="result" value="paid" class="btn-brand">{{ __('site.fake_payment.paid') }}</button>
                <button type="submit" name="result" value="failed"
                        class="rounded-sm border border-stone-300 px-4 py-2 text-sm font-bold text-stone-700 hover:border-red-600 hover:text-red-700">
                    {{ __('site.fake_payment.failed') }}
                </button>
            </form>
        @else
            <p class="mt-6 text-sm text-stone-700">{{ __('site.fake_payment.done') }}</p>
        @endif

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('bookings.show', ['code' => $booking->code]) }}" class="text-brand-600 hover:underline">{{ __('site.fake_payment.back') }}</a>
        </p>
    </div>
</x-layouts.site>
