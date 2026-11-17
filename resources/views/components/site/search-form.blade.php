@props(['action' => null, 'stay' => null, 'checkIn' => null, 'stacked' => false, 'prefix' => 'search', 'submit' => null])

@php
    use App\Domain\Inventory\SearchOrder;
    use App\Support\StaySearch;

    $today = today()->toDateString();
    $selected = ($stay?->checkIn ?? $checkIn)?->toDateString() ?? $today;
    $values = [
        'nights' => $stay?->nights ?? 1,
        'guests' => $stay?->guests ?? StaySearch::DEFAULT_GUESTS,
        'rooms' => $stay?->rooms ?? 1,
    ];
    $limits = [
        'nights' => (int) config('booking.max_nights'),
        'guests' => (int) config('booking.max_guests'),
        'rooms' => (int) config('booking.max_rooms'),
    ];
    // Urutan hasil yang sedang dipilih ikut dibawa saat pencarian diubah.
    $order = SearchOrder::fromQuery(request()->query('sort'));
    $field = 'mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm';
@endphp

{{--
    Formulir cari kamar: ke daftar kamar situs hotel (bawaan), ke pencarian semua hotel, atau ke detail kamar.
    Hasilnya menampilkan ketersediaan dan harga untuk seluruh masa menginap.
--}}
<form method="GET" action="{{ $action ?? route('rooms.index') }}"
      {{ $attributes->class($stacked ? ['space-y-3'] : ['grid gap-4 rounded-sm bg-white p-5 shadow-lg sm:grid-cols-2 lg:grid-cols-5 lg:items-end']) }}>
    <div>
        <label for="{{ $prefix }}-check-in" class="block text-sm font-bold text-stone-700">{{ __('site.search.check_in') }}</label>
        <input id="{{ $prefix }}-check-in" name="check_in" type="date" value="{{ $selected }}" min="{{ $today }}" required class="{{ $field }}">
    </div>

    @foreach (['nights', 'guests', 'rooms'] as $name)
        <div>
            <label for="{{ $prefix }}-{{ $name }}" class="block text-sm font-bold text-stone-700">{{ __('site.search.'.$name) }}</label>
            <select id="{{ $prefix }}-{{ $name }}" name="{{ $name }}" class="{{ $field }}">
                @foreach (range(1, $limits[$name]) as $number)
                    <option value="{{ $number }}" @selected($values[$name] === $number)>{{ $number }}</option>
                @endforeach
            </select>
        </div>
    @endforeach

    @if ($order !== SearchOrder::Recommended)
        <input type="hidden" name="sort" value="{{ $order->value }}">
    @endif

    <button type="submit" @class(['btn-brand', 'w-full' => $stacked, 'h-10 sm:col-span-2 lg:col-span-1' => ! $stacked])>
        {{ $submit ?? __('site.search.submit') }}
    </button>
</form>
