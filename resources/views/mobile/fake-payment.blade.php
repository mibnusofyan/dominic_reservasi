@php
    use App\Domain\Payment\PaymentStatus;
    use App\Support\Money;
@endphp

{{-- Halaman bayar tiruan booking aplikasi, hanya untuk lokal dan tes, pengganti halaman bayar Doku. --}}
@extends('mobile.layout')

@section('title', __('mobile.pages.fake_title'))

@section('content')
    <h1>{{ __('mobile.pages.fake_title') }}</h1>
    <p class="note" role="note">{{ __('mobile.pages.fake_notice') }}</p>

    <dl>
        <dt>{{ __('mobile.pages.fake_booking') }}</dt>
        <dd>{{ $booking->code }}</dd>
        <dt>{{ __('mobile.pages.fake_amount') }}</dt>
        <dd>{{ Money::rupiah($payment->amount) }}</dd>
    </dl>

    @if ($payment->status === PaymentStatus::Pending)
        <form method="POST" action="{{ $action }}">
            <button type="submit" name="result" value="paid" class="button">{{ __('mobile.pages.fake_paid') }}</button>
            <button type="submit" name="result" value="failed" class="button secondary">{{ __('mobile.pages.fake_failed') }}</button>
        </form>
    @else
        <p>{{ __('mobile.pages.fake_closed') }}</p>
        <a class="button" href="{{ $returnUrl }}">{{ __('mobile.pages.return_title') }}</a>
    @endif
@endsection
