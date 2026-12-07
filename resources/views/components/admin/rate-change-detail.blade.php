@props(['entry'])

@php
    use App\Http\Admin\ActivityEntry;
    use App\Http\Admin\Controllers\RateController;
    use App\Support\Money;
    use Carbon\CarbonImmutable;

    $range = $entry->getProperty('range');
    $weekdays = $entry->getProperty('weekdays');
    $changes = (array) $entry->getProperty('changes', []);
    $price = $entry->getProperty('price');
    $allotment = $entry->getProperty('allotment');
    $single = ! is_array($range) && count($changes) === 1;

    // Nilai yang diisi (tidak ada saat malam dijadikan belum diatur), lalu rentang dan hari, atau satu malam itu.
    $parts = array_filter([
        $price !== null ? 'Harga '.Money::rupiah((int) $price) : null,
        $allotment !== null ? 'Jatah '.$allotment : null,
        match (true) {
            is_array($range) => CarbonImmutable::parse($range['from'])->translatedFormat('j M Y').' – '.CarbonImmutable::parse($range['to'])->translatedFormat('j M Y')
                .(is_array($weekdays) && count($weekdays) < 7
                    ? ' ('.implode(', ', array_map(fn ($day) => RateController::WEEKDAYS[(int) $day] ?? $day, $weekdays)).')'
                    : ''),
            $single => CarbonImmutable::parse($changes[0]['date'])->translatedFormat('j M Y').': '
                .ActivityEntry::nightlyValue($changes[0]['from'] ?? null).' → '.ActivityEntry::nightlyValue($changes[0]['to'] ?? null),
            default => null,
        },
    ]);
@endphp

{{-- Keterangan catatan harga dan jatah per malam (App\Domain\Inventory\NightlyRates): nilai baru, lalu rentang dan hari
     pada ubah massal, atau nilai lama dan baru bila hanya satu malam. Pada ubah massal, nilai lama dan baru setiap malam
     ada di rincian yang bisa dibuka, dikelompokkan supaya rentang panjang tetap terbaca. Malam yang dijadikan belum
     diatur bernilai baru "belum diatur". Dipakai di kalender dan log aktivitas. --}}
<div {{ $attributes->class('text-xs text-slate-600') }}>
    {{ implode(' · ', $parts) }}

    @if (! $single && $changes !== [])
        <details class="mt-1">
            <summary class="cursor-pointer font-medium text-slate-700">Nilai lama dan baru per malam</summary>
            <ul class="mt-1 max-h-64 list-disc space-y-1 overflow-y-auto pl-5">
                @foreach (ActivityEntry::nightlyChangeGroups($entry) as $group)
                    <li>{{ $group['change'] }} ({{ $group['nights'] }} malam): {{ $group['dates'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
