@props(['entry'])

@php
    use App\Domain\Booking\BookingEvent;
    use App\Domain\Booking\BookingStatus;
    use App\Http\Admin\StatusBadge;
    use App\Support\Money;

    $from = BookingStatus::tryFrom((string) $entry->getProperty('from'));
@endphp

{{-- Keterangan catatan status booking (App\Domain\Booking\BookingHistory): alasan pembatalan dan email ke tamu, atau
     tagihannya. Dipakai di rincian booking dan log aktivitas. --}}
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
        @if (is_string($entry->getProperty('method')) && $entry->getProperty('method') !== '') · {{ \App\Domain\Payment\PaymentMethod::label($entry->getProperty('method'), 'id') }} @endif
    </p>
@endif
