@php
    use App\Support\Money;

    $hotel = $booking->hotel;
    $line = $booking->rooms->first();
    $roomName = $line?->room_name ?? '';
    $nights = $booking->nights->sortBy('date');
    $nightCount = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
    $nightsText = trans_choice('site.search.nights_count', $nightCount, ['count' => $nightCount]);
    // Booking lama hasil impor tidak punya harga per malam; rinciannya satu baris kamar.
    $perNight = $nights->isNotEmpty() && $nights->every(fn ($night) => $night->unit_price !== null);
@endphp
<!DOCTYPE html>
{{-- Invoice untuk dompdf: HTML sederhana dengan CSS 2.1. Huruf DejaVu Sans dibawa dompdf dan memuat tanda × dan –. --}}
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('site.invoice.title', ['code' => $booking->code]) }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #292524; }
        h1 { font-size: 20px; margin: 0 0 6px; letter-spacing: 1px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .muted { color: #78716c; }
        .badge { padding: 2px 8px; border: 1px solid #15803d; color: #15803d; font-weight: bold; }
        .section { margin-top: 22px; }
        .label { font-weight: bold; margin-bottom: 4px; }
        .items th, .items td { padding: 6px 8px; border-bottom: 1px solid #e7e5e4; text-align: left; }
        .items th { background: #f5f5f4; }
        .num { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; font-size: 12px; border-top: 2px solid #292524; border-bottom: 0; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width: 55%;">
                <div style="font-size: 14px; font-weight: bold;">{{ $hotel->name }}</div>
                @if ($hotel->address)
                    <div class="muted">{{ $hotel->address }}</div>
                @endif
                @if ($hotel->phone)
                    <div class="muted">{{ $hotel->phone }}</div>
                @endif
                {{-- Email umum hotel, seperti invoice situs lama; alamat staf reservasi internal. --}}
                @if ($hotel->email)
                    <div class="muted">{{ $hotel->email }}</div>
                @endif
            </td>
            <td style="text-align: right;">
                <h1>INVOICE</h1>
                <span class="badge">{{ __('site.booking.status.paid') }}</span>
                <div style="margin-top: 8px;">{{ __('site.invoice.number') }}: <strong>{{ $booking->code }}</strong></div>
                @if ($booking->paid_at)
                    <div>{{ __('site.invoice.paid_at') }}: {{ $booking->paid_at->translatedFormat('j F Y, H:i') }}</div>
                @endif
                @if ($payment?->method)
                    <div>{{ __('site.invoice.method') }}: {{ \App\Domain\Payment\PaymentMethod::label($payment->method) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="section">
        <tr>
            <td style="width: 50%;">
                <div class="label">{{ __('site.invoice.bill_to') }}</div>
                <div>{{ $booking->guest_name }}</div>
                @if ($booking->guest_email)
                    <div class="muted">{{ $booking->guest_email }}</div>
                @endif
                @if ($booking->guest_phone)
                    <div class="muted">{{ $booking->guest_phone }}</div>
                @endif
            </td>
            <td>
                <div class="label">{{ __('site.invoice.stay') }}</div>
                <div>{{ __('site.booking.check_in') }}: {{ $booking->check_in_date->translatedFormat('l, j F Y') }}</div>
                <div>{{ __('site.booking.check_out') }}: {{ $booking->check_out_date->translatedFormat('l, j F Y') }}</div>
                <div>{{ $nightsText }} · {{ trans_choice('site.search.guests_count', $booking->guest_count, ['count' => $booking->guest_count]) }}</div>
                @if ($booking->pickup_point)
                    <div>{{ __('site.booking.pickup') }}: {{ __('site.checkout.pickup_points.'.$booking->pickup_point->value) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="items section">
        <thead>
            <tr>
                <th>{{ __('site.invoice.description') }}</th>
                <th class="num">{{ __('site.invoice.quantity') }}</th>
                <th class="num">{{ __('site.invoice.price') }}</th>
                <th class="num">{{ __('site.invoice.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @if ($perNight)
                @foreach ($nights as $night)
                    <tr>
                        <td>{{ __('site.invoice.room_night', ['room' => $roomName, 'date' => $night->date->translatedFormat('D, j M Y')]) }}</td>
                        <td class="num">{{ $night->quantity }}</td>
                        <td class="num">{{ Money::rupiah((int) $night->unit_price) }}</td>
                        <td class="num">{{ Money::rupiah((int) $night->unit_price * $night->quantity) }}</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td>{{ __('site.invoice.room_stay', ['room' => $roomName, 'nights' => $nightsText]) }}</td>
                    <td class="num">{{ $line?->quantity ?? 1 }}</td>
                    <td class="num"></td>
                    <td class="num">{{ Money::rupiah($booking->room_subtotal) }}</td>
                </tr>
            @endif
            @if ($booking->extrabed_quantity > 0)
                <tr>
                    <td>{{ __('site.invoice.extrabed', ['nights' => $nightsText]) }}</td>
                    <td class="num">{{ $booking->extrabed_quantity }}</td>
                    <td class="num"></td>
                    <td class="num">{{ Money::rupiah($booking->extrabed_total) }}</td>
                </tr>
            @endif
            @foreach ($booking->discounts as $discount)
                <tr>
                    <td>{{ __('site.booking.discount_types.'.$discount->type->value, ['code' => $discount->promoCode?->code]) }}</td>
                    <td class="num"></td>
                    <td class="num"></td>
                    <td class="num">– {{ Money::rupiah($discount->amount) }}</td>
                </tr>
            @endforeach
            @if ($booking->payment_fee > 0)
                <tr>
                    <td>{{ __('site.booking.fee') }}</td>
                    <td class="num"></td>
                    <td class="num"></td>
                    <td class="num">{{ Money::rupiah($booking->payment_fee) }}</td>
                </tr>
            @endif
            <tr class="total">
                <td colspan="3">{{ __('site.invoice.total_paid') }}</td>
                <td class="num">{{ Money::rupiah($booking->total + $booking->payment_fee) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($booking->special_request)
        <div class="section">
            <div class="label">{{ __('site.booking.special_request') }}</div>
            <div>{{ $booking->special_request }}</div>
        </div>
    @endif

    <p class="section muted">{{ __('site.invoice.thanks', ['hotel' => $hotel->name]) }}</p>
</body>
</html>
