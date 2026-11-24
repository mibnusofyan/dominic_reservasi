@props(['entry'])

@php
    use App\Http\Admin\Controllers\RateController;
    use App\Support\Money;
    use Carbon\CarbonImmutable;

    $range = $entry->getProperty('range');
    $weekdays = $entry->getProperty('weekdays');
    $changes = (array) $entry->getProperty('changes', []);
    $price = $entry->getProperty('price');
    $allotment = $entry->getProperty('allotment');
@endphp

{{-- Keterangan catatan harga dan jatah per malam (App\Domain\Inventory\NightlyRates): nilai baru, lalu rentang dan hari
     pada ubah massal, atau nilai lama dan baru bila hanya satu malam. Dipakai di kalender dan log aktivitas. --}}
<div {{ $attributes->class('text-xs text-slate-600') }}>
    @if ($price !== null) Harga {{ Money::rupiah((int) $price) }} @endif
    @if ($price !== null && $allotment !== null) · @endif
    @if ($allotment !== null) Jatah {{ $allotment }} @endif
    ·
    @if (is_array($range))
        {{ CarbonImmutable::parse($range['from'])->translatedFormat('j M Y') }} – {{ CarbonImmutable::parse($range['to'])->translatedFormat('j M Y') }}
        @if (is_array($weekdays) && count($weekdays) < 7)
            ({{ implode(', ', array_map(fn ($day) => RateController::WEEKDAYS[(int) $day] ?? $day, $weekdays)) }})
        @endif
    @elseif (count($changes) === 1)
        @php
            $change = $changes[0];
        @endphp
        {{ CarbonImmutable::parse($change['date'])->translatedFormat('j M Y') }}:
        {{ $change['from'] === null ? 'belum diatur' : Money::rupiah((int) $change['from']['price']).', jatah '.$change['from']['allotment'] }}
        → {{ Money::rupiah((int) $change['to']['price']) }}, jatah {{ $change['to']['allotment'] }}
    @endif
</div>
